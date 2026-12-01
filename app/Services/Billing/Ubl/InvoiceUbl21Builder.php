<?php

namespace App\Services\Billing\Ubl;

use App\Models\ElectronicDocument;
use DOMDocument;
use DOMElement;
use RuntimeException;

class InvoiceUbl21Builder
{
    private const CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    private const CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';
    private const INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';

    public function build(ElectronicDocument $document): string
    {
        $document->loadMissing(['items', 'company']);
        $company = $document->company;
        $customer = $document->customer_snapshot ?? [];

        if (! $company || ! $company->ruc || ! $company->legal_name) {
            throw new RuntimeException('La empresa emisora requiere RUC y razón social para generar el XML UBL.');
        }

        foreach (['document_type', 'document_number', 'name'] as $field) {
            if (empty($customer[$field])) {
                throw new RuntimeException("El snapshot del cliente no contiene el campo obligatorio: {$field}.");
            }
        }

        if ($document->items->isEmpty()) {
            throw new RuntimeException('No se puede generar un XML UBL sin líneas de detalle.');
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $root = $dom->createElementNS(self::INVOICE, 'Invoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', self::CAC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', self::CBC);
        $dom->appendChild($root);

        $this->cbc($dom, $root, 'UBLVersionID', '2.1');
        $this->cbc($dom, $root, 'CustomizationID', '2.0');
        $this->cbc($dom, $root, 'ProfileID', '0101');
        $this->cbc($dom, $root, 'ID', $document->series.'-'.str_pad((string) $document->number, 8, '0', STR_PAD_LEFT));
        $this->cbc($dom, $root, 'IssueDate', $document->issue_date->toDateString());
        $this->cbc($dom, $root, 'InvoiceTypeCode', '01', [
            'listID' => '0101',
            'listName' => 'Tipo de Documento',
            'listAgencyName' => 'PE:SUNAT',
            'name' => 'Factura',
        ]);
        $this->cbc($dom, $root, 'DocumentCurrencyCode', $document->currency);

        $this->appendSupplier($dom, $root, $company);
        $this->appendCustomer($dom, $root, $customer);
        $this->appendTaxTotals($dom, $root, $document);
        $this->appendLegalMonetaryTotal($dom, $root, $document);

        foreach ($document->items as $index => $item) {
            $this->appendInvoiceLine($dom, $root, $item, $index + 1, $document->currency);
        }

        return $dom->saveXML() ?: throw new RuntimeException('No se pudo serializar el XML UBL.');
    }

    private function appendSupplier(DOMDocument $dom, DOMElement $root, $company): void
    {
        $supplier = $this->cac($dom, $root, 'AccountingSupplierParty');
        $party = $this->cac($dom, $supplier, 'Party');
        $identification = $this->cac($dom, $party, 'PartyIdentification');
        $id = $this->cbc($dom, $identification, 'ID', $company->ruc, ['schemeID' => '6']);
        $id->setAttribute('schemeName', 'Documento de Identidad');
        $id->setAttribute('schemeAgencyName', 'PE:SUNAT');
        $id->setAttribute('schemeURI', 'urn:pe:gob:sunat:cpe:see:gem:catalogos:catalogo06');
        $legal = $this->cac($dom, $party, 'PartyLegalEntity');
        $this->cbc($dom, $legal, 'RegistrationName', $company->legal_name);
        if ($company->address || $company->ubigeo) {
            $address = $this->cac($dom, $legal, 'RegistrationAddress');
            if ($company->ubigeo) {
                $this->cbc($dom, $address, 'ID', $company->ubigeo);
            }
            if ($company->address) {
                $line = $this->cac($dom, $address, 'AddressLine');
                $this->cbc($dom, $line, 'Line', $company->address);
            }
            $this->cbc($dom, $address, 'AddressTypeCode', '0000');
            $country = $this->cac($dom, $address, 'Country');
            $this->cbc($dom, $country, 'IdentificationCode', 'PE');
        }
    }

    private function appendCustomer(DOMDocument $dom, DOMElement $root, array $customer): void
    {
        $account = $this->cac($dom, $root, 'AccountingCustomerParty');
        $party = $this->cac($dom, $account, 'Party');
        $identification = $this->cac($dom, $party, 'PartyIdentification');
        $this->cbc($dom, $identification, 'ID', $customer['document_number'], [
            'schemeID' => (string) $customer['document_type'],
            'schemeName' => 'Documento de Identidad',
            'schemeAgencyName' => 'PE:SUNAT',
            'schemeURI' => 'urn:pe:gob:sunat:cpe:see:gem:catalogos:catalogo06',
        ]);
        $legal = $this->cac($dom, $party, 'PartyLegalEntity');
        $this->cbc($dom, $legal, 'RegistrationName', $customer['name']);
        if (! empty($customer['address'])) {
            $address = $this->cac($dom, $legal, 'RegistrationAddress');
            if (! empty($customer['ubigeo'])) {
                $this->cbc($dom, $address, 'ID', $customer['ubigeo']);
            }
            $line = $this->cac($dom, $address, 'AddressLine');
            $this->cbc($dom, $line, 'Line', $customer['address']);
            $country = $this->cac($dom, $address, 'Country');
            $this->cbc($dom, $country, 'IdentificationCode', $customer['country_code'] ?: 'PE');
        }
    }

    private function appendTaxTotals(DOMDocument $dom, DOMElement $root, ElectronicDocument $document): void
    {
        $taxTotal = $this->cac($dom, $root, 'TaxTotal');
        $this->amount($dom, $taxTotal, 'TaxAmount', $document->igv, $document->currency);

        $groups = [
            '10' => ['base' => $document->taxable_total, 'tax' => $document->igv, 'id' => 'S', 'name' => 'IGV', 'type' => 'VAT', 'rate' => config('billing.igv_rate', 18)],
            '20' => ['base' => $document->exempt_total, 'tax' => '0.00', 'id' => 'E', 'name' => 'EXO', 'type' => 'VAT', 'rate' => 0],
            '30' => ['base' => $document->unaffected_total, 'tax' => '0.00', 'id' => 'O', 'name' => 'INA', 'type' => 'FRE', 'rate' => 0],
        ];

        foreach ($groups as $code => $group) {
            if ((float) $group['base'] <= 0) {
                continue;
            }
            $subtotal = $this->cac($dom, $taxTotal, 'TaxSubtotal');
            $this->amount($dom, $subtotal, 'TaxableAmount', $group['base'], $document->currency);
            $this->amount($dom, $subtotal, 'TaxAmount', $group['tax'], $document->currency);
            $category = $this->cac($dom, $subtotal, 'TaxCategory');
            $this->cbc($dom, $category, 'ID', $group['id']);
            $this->cbc($dom, $category, 'Percent', (string) $group['rate']);
            $this->cbc($dom, $category, 'TaxExemptionReasonCode', $code);
            $scheme = $this->cac($dom, $category, 'TaxScheme');
            $this->cbc($dom, $scheme, 'ID', match ($code) { '20' => '9997', '30' => '9998', default => '1000' });
            $this->cbc($dom, $scheme, 'Name', $group['name']);
            $this->cbc($dom, $scheme, 'TaxTypeCode', $group['type']);
        }
    }

    private function appendLegalMonetaryTotal(DOMDocument $dom, DOMElement $root, ElectronicDocument $document): void
    {
        $total = $this->cac($dom, $root, 'LegalMonetaryTotal');
        $this->amount($dom, $total, 'LineExtensionAmount', $document->subtotal, $document->currency);
        $this->amount($dom, $total, 'TaxExclusiveAmount', $document->subtotal, $document->currency);
        $this->amount($dom, $total, 'TaxInclusiveAmount', $document->total, $document->currency);
        $this->amount($dom, $total, 'PayableAmount', $document->total, $document->currency);
    }

    private function appendInvoiceLine(DOMDocument $dom, DOMElement $root, $item, int $lineNumber, string $currency): void
    {
        $line = $this->cac($dom, $root, 'InvoiceLine');
        $this->cbc($dom, $line, 'ID', (string) $lineNumber);
        $this->cbc($dom, $line, 'InvoicedQuantity', $item->quantity, ['unitCode' => $item->unit_code ?: 'NIU']);
        $this->amount($dom, $line, 'LineExtensionAmount', $item->line_subtotal, $currency);

        $taxTotal = $this->cac($dom, $line, 'TaxTotal');
        $this->amount($dom, $taxTotal, 'TaxAmount', $item->igv_amount, $currency);
        $subtotal = $this->cac($dom, $taxTotal, 'TaxSubtotal');
        $this->amount($dom, $subtotal, 'TaxableAmount', $item->line_subtotal, $currency);
        $this->amount($dom, $subtotal, 'TaxAmount', $item->igv_amount, $currency);
        $category = $this->cac($dom, $subtotal, 'TaxCategory');
        $affectation = (string) $item->igv_affectation;
        $categoryId = ['10' => 'S', '20' => 'E', '30' => 'O'][$affectation] ?? 'O';
        $this->cbc($dom, $category, 'ID', $categoryId);
        $this->cbc($dom, $category, 'Percent', $item->tax_rate);
        $this->cbc($dom, $category, 'TaxExemptionReasonCode', $affectation);
        $scheme = $this->cac($dom, $category, 'TaxScheme');
        $this->cbc($dom, $scheme, 'ID', match ($affectation) { '20' => '9997', '30' => '9998', default => '1000' });
        $this->cbc($dom, $scheme, 'Name', $affectation === '10' ? 'IGV' : ($affectation === '20' ? 'EXO' : 'INA'));
        $this->cbc($dom, $scheme, 'TaxTypeCode', $affectation === '30' ? 'FRE' : 'VAT');

        $itemNode = $this->cac($dom, $line, 'Item');
        $this->cbc($dom, $itemNode, 'Description', $item->description);
        if ($item->product_sku) {
            $sellersId = $this->cac($dom, $itemNode, 'SellersItemIdentification');
            $this->cbc($dom, $sellersId, 'ID', $item->product_sku);
        }

        $price = $this->cac($dom, $line, 'Price');
        $quantity = (float) $item->quantity;
        $unitValue = $quantity > 0 ? number_format(((float) $item->line_subtotal) / $quantity, 10, '.', '') : '0.0000000000';
        $this->amount($dom, $price, 'PriceAmount', $unitValue, $currency);
    }

    private function cbc(DOMDocument $dom, DOMElement $parent, string $name, string $value, array $attributes = []): DOMElement
    {
        $element = $dom->createElementNS(self::CBC, 'cbc:'.$name);
        $element->appendChild($dom->createTextNode($value));
        foreach ($attributes as $key => $attributeValue) {
            $element->setAttribute($key, (string) $attributeValue);
        }
        $parent->appendChild($element);

        return $element;
    }

    private function cac(DOMDocument $dom, DOMElement $parent, string $name): DOMElement
    {
        $element = $dom->createElementNS(self::CAC, 'cac:'.$name);
        $parent->appendChild($element);

        return $element;
    }

    private function amount(DOMDocument $dom, DOMElement $parent, string $name, string|int|float $value, string $currency): DOMElement
    {
        return $this->cbc($dom, $parent, $name, (string) $value, ['currencyID' => $currency]);
    }
}
