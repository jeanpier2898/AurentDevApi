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
    private const SUNAT_CATALOG_BASE = 'urn:pe:gob:sunat:cpe:see:gem:catalogos:catalogo';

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
        $this->cbc($dom, $root, 'ProfileID', '0101', [
            'schemeName' => 'SUNAT:Identificador de Tipo de Operación',
            'schemeAgencyName' => 'PE:SUNAT',
            'schemeURI' => self::SUNAT_CATALOG_BASE.'17',
        ]);
        $this->cbc($dom, $root, 'ID', $document->series.'-'.str_pad((string) $document->number, 8, '0', STR_PAD_LEFT));
        $this->cbc($dom, $root, 'IssueDate', $document->issue_date->toDateString());
        $this->cbc($dom, $root, 'InvoiceTypeCode', '01', [
            'listAgencyName' => 'PE:SUNAT',
            'listName' => 'SUNAT:Identificador de Tipo de Documento',
            'listURI' => self::SUNAT_CATALOG_BASE.'01',
        ]);
        $this->cbc($dom, $root, 'DocumentCurrencyCode', $document->currency, [
            'listID' => 'ISO 4217 Alpha',
            'listName' => 'Currency',
            'listAgencyName' => 'United Nations Economic Commission for Europe',
        ]);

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

        if ($company->trade_name) {
            $partyName = $this->cac($dom, $party, 'PartyName');
            $this->cbc($dom, $partyName, 'Name', $company->trade_name);
        }

        $taxScheme = $this->cac($dom, $party, 'PartyTaxScheme');
        $this->cbc($dom, $taxScheme, 'RegistrationName', $company->legal_name);
        $this->cbc($dom, $taxScheme, 'CompanyID', $company->ruc, $this->identityAttributes('6'));

        $scheme = $this->cac($dom, $taxScheme, 'TaxScheme');
        $this->cbc($dom, $scheme, 'ID', '1000');

        if ($company->address || $company->ubigeo) {
            $address = $this->cac($dom, $taxScheme, 'RegistrationAddress');
            $this->cbc($dom, $address, 'AddressTypeCode', '0000');
            if ($company->address) {
                $line = $this->cac($dom, $address, 'AddressLine');
                $this->cbc($dom, $line, 'Line', $company->address);
            }
            if ($company->ubigeo) {
                $this->cbc($dom, $address, 'CountrySubentityCode', $company->ubigeo);
            }
            $country = $this->cac($dom, $address, 'Country');
            $this->cbc($dom, $country, 'IdentificationCode', 'PE', [
                'listID' => 'ISO 3166-1',
                'listAgencyName' => 'United Nations Economic Commission for Europe',
                'listName' => 'Country',
            ]);
        }
    }

    private function appendCustomer(DOMDocument $dom, DOMElement $root, array $customer): void
    {
        $account = $this->cac($dom, $root, 'AccountingCustomerParty');
        $party = $this->cac($dom, $account, 'Party');
        $taxScheme = $this->cac($dom, $party, 'PartyTaxScheme');
        $this->cbc($dom, $taxScheme, 'RegistrationName', $customer['name']);
        $this->cbc($dom, $taxScheme, 'CompanyID', $customer['document_number'], $this->identityAttributes((string) $customer['document_type']));
        $scheme = $this->cac($dom, $taxScheme, 'TaxScheme');
        $this->cbc($dom, $scheme, 'ID', '-');
    }

    private function appendTaxTotals(DOMDocument $dom, DOMElement $root, ElectronicDocument $document): void
    {
        $taxTotal = $this->cac($dom, $root, 'TaxTotal');
        $this->amount($dom, $taxTotal, 'TaxAmount', $document->igv, $document->currency);

        $igvRate = (float) config('billing.igv_rate', 18);
        $groups = [
            '10' => ['base' => $document->taxable_total, 'tax' => $document->igv, 'id' => 'S', 'name' => 'IGV', 'type' => 'VAT', 'scheme' => '1000'],
            '20' => ['base' => $document->exempt_total, 'tax' => '0.00', 'id' => 'E', 'name' => 'EXONERADO', 'type' => 'VAT', 'scheme' => '9997'],
            '30' => ['base' => $document->unaffected_total, 'tax' => '0.00', 'id' => 'O', 'name' => 'INAFECTO', 'type' => 'FRE', 'scheme' => '9998'],
        ];

        foreach ($groups as $code => $group) {
            if ((float) $group['base'] <= 0) {
                continue;
            }

            $subtotal = $this->cac($dom, $taxTotal, 'TaxSubtotal');
            $this->amount($dom, $subtotal, 'TaxableAmount', $group['base'], $document->currency);
            $this->amount($dom, $subtotal, 'TaxAmount', $group['tax'], $document->currency);
            $category = $this->cac($dom, $subtotal, 'TaxCategory');
            $this->cbc($dom, $category, 'ID', $group['id'], $this->taxCategoryAttributes());
            $this->cbc($dom, $category, 'Percent', number_format($igvRate, 2, '.', ''));
            $this->cbc($dom, $category, 'TaxExemptionReasonCode', $code, $this->taxAffectationAttributes());
            $scheme = $this->cac($dom, $category, 'TaxScheme');
            $this->cbc($dom, $scheme, 'ID', $group['scheme'], $this->taxSchemeAttributes());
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

        $discountTotal = 0.0;
        foreach ($document->items as $item) {
            $taxRate = (float) $item->tax_rate;
            $discountTotal += round(
                (float) $item->discount_amount / (1 + ($taxRate / 100)),
                2,
                PHP_ROUND_HALF_UP
            );
        }

        if ($discountTotal > 0) {
            $this->amount($dom, $total, 'AllowanceTotalAmount', number_format($discountTotal, 2, '.', ''), $document->currency);
        }

        $this->amount($dom, $total, 'PayableAmount', $document->total, $document->currency);
    }

    private function appendInvoiceLine(DOMDocument $dom, DOMElement $root, $item, int $lineNumber, string $currency): void
    {
        $line = $this->cac($dom, $root, 'InvoiceLine');
        $this->cbc($dom, $line, 'ID', (string) $lineNumber);
        $this->cbc($dom, $line, 'InvoicedQuantity', $item->quantity, [
            'unitCode' => $item->unit_code ?: 'NIU',
            'unitCodeListID' => 'UN/ECE rec 20',
            'unitCodeListAgencyName' => 'United Nations Economic Commission for Europe',
        ]);
        $this->amount($dom, $line, 'LineExtensionAmount', $item->line_subtotal, $currency);

        $quantity = (float) $item->quantity;
        $unitPrice = (float) $item->unit_price;
        $discountPercent = (float) $item->discount_percent;
        $taxRate = (float) $item->tax_rate;
        $unitValue = $unitPrice / (1 + ($taxRate / 100));
        $discountBaseAmount = round(
            (float) $item->discount_amount / (1 + ($taxRate / 100)),
            2,
            PHP_ROUND_HALF_UP
        );
        $baseAmount = (float) $item->line_subtotal + $discountBaseAmount;
        $discountedGrossUnitPrice = $unitPrice * (1 - ($discountPercent / 100));

        $pricingReference = $this->cac($dom, $line, 'PricingReference');
        $alternativePrice = $this->cac($dom, $pricingReference, 'AlternativeConditionPrice');
        $this->amount($dom, $alternativePrice, 'PriceAmount', number_format($discountedGrossUnitPrice, 10, '.', ''), $currency);
        $this->cbc($dom, $alternativePrice, 'PriceTypeCode', '01', [
            'listName' => 'SUNAT:Indicador de Tipo de Precio',
            'listAgencyName' => 'PE:SUNAT',
            'listURI' => self::SUNAT_CATALOG_BASE.'16',
        ]);

        if ($discountPercent > 0 && $discountBaseAmount > 0) {
            $allowance = $this->cac($dom, $line, 'AllowanceCharge');
            $this->cbc($dom, $allowance, 'ChargeIndicator', 'false');
            $this->cbc($dom, $allowance, 'AllowanceChargeReasonCode', '00');
            $this->cbc($dom, $allowance, 'MultiplierFactorNumeric', number_format($discountPercent / 100, 10, '.', ''));
            $this->amount($dom, $allowance, 'Amount', number_format($discountBaseAmount, 2, '.', ''), $currency);
            $this->amount($dom, $allowance, 'BaseAmount', number_format($baseAmount, 2, '.', ''), $currency);
        }

        $taxTotal = $this->cac($dom, $line, 'TaxTotal');
        $this->amount($dom, $taxTotal, 'TaxAmount', $item->igv_amount, $currency);
        $subtotal = $this->cac($dom, $taxTotal, 'TaxSubtotal');
        $this->amount($dom, $subtotal, 'TaxableAmount', $item->line_subtotal, $currency);
        $this->amount($dom, $subtotal, 'TaxAmount', $item->igv_amount, $currency);
        $category = $this->cac($dom, $subtotal, 'TaxCategory');
        $affectation = (string) $item->igv_affectation;
        $categoryId = ['10' => 'S', '20' => 'E', '30' => 'O'][$affectation] ?? 'O';
        $this->cbc($dom, $category, 'ID', $categoryId, $this->taxCategoryAttributes());
        $this->cbc($dom, $category, 'Percent', number_format((float) config('billing.igv_rate', 18), 2, '.', ''));
        $this->cbc($dom, $category, 'TaxExemptionReasonCode', $affectation, $this->taxAffectationAttributes());

        $scheme = $this->cac($dom, $category, 'TaxScheme');
        $schemeId = match ($affectation) { '20' => '9997', '30' => '9998', default => '1000' };
        $schemeName = match ($affectation) { '20' => 'EXONERADO', '30' => 'INAFECTO', default => 'IGV' };
        $schemeType = $affectation === '30' ? 'FRE' : 'VAT';
        $this->cbc($dom, $scheme, 'ID', $schemeId, $this->taxSchemeAttributes());
        $this->cbc($dom, $scheme, 'Name', $schemeName);
        $this->cbc($dom, $scheme, 'TaxTypeCode', $schemeType);

        $itemNode = $this->cac($dom, $line, 'Item');
        $this->cbc($dom, $itemNode, 'Description', $item->description);
        if ($item->product_sku) {
            $sellersId = $this->cac($dom, $itemNode, 'SellersItemIdentification');
            $this->cbc($dom, $sellersId, 'ID', $item->product_sku);
        }

        $price = $this->cac($dom, $line, 'Price');
        $this->amount($dom, $price, 'PriceAmount', number_format($unitValue, 10, '.', ''), $currency);
    }

    private function identityAttributes(string $documentType): array
    {
        return [
            'schemeID' => $documentType,
            'schemeName' => 'SUNAT:Identificador de Documento de Identidad',
            'schemeAgencyName' => 'PE:SUNAT',
            'schemeURI' => self::SUNAT_CATALOG_BASE.'06',
        ];
    }

    private function taxCategoryAttributes(): array
    {
        return [
            'schemeID' => 'UN/ECE 5305',
            'schemeName' => 'Tax Category Identifier',
            'schemeAgencyName' => 'United Nations Economic Commission for Europe',
        ];
    }

    private function taxAffectationAttributes(): array
    {
        return [
            'listAgencyName' => 'PE:SUNAT',
            'listName' => 'SUNAT:Codigo de Tipo de Afectación del IGV',
            'listURI' => self::SUNAT_CATALOG_BASE.'07',
        ];
    }

    private function taxSchemeAttributes(): array
    {
        return [
            'schemeID' => 'UN/ECE 5153',
            'schemeName' => 'Tax Scheme Identifier',
            'schemeAgencyName' => 'United Nations Economic Commission for Europe',
        ];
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
