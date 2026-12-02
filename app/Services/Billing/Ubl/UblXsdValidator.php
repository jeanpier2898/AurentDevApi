<?php

namespace App\\Services\\Billing\\Ubl;

use DOMDocument;
use RuntimeException;

class UblXsdValidator
{
    /**
     * @return array{valid: bool, errors: array<int, array{message: string, line: int, column: int, level: int, code: int}>}
     */
    public function validate(string $xml, ?string $schemaPath = null): array
    {
        $configuredPath = $schemaPath ?? config('billing.sunat.invoice_xsd');
        $resolvedSchemaPath = is_string($configuredPath) ? realpath($configuredPath) : false;

        if ($resolvedSchemaPath === false || ! is_file($resolvedSchemaPath) || ! is_readable($resolvedSchemaPath)) {
            throw new UblSchemaNotConfigured(
                'No se encontró el XSD oficial de factura UBL 2.1. Configure BILLING_SUNAT_INVOICE_XSD.'
            );
        }

        $previousInternalErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $document->resolveExternals = false;
            $document->substituteEntities = false;
            $document->validateOnParse = false;

            if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
                return $this->result(false);
            }

            if ($document->doctype !== null) {
                return [
                    'valid' => false,
                    'errors' => [[
                        'message' => 'No se permiten declaraciones DOCTYPE en documentos XML.',
                        'line' => 0,
                        'column' => 0,
                        'level' => LIBXML_ERR_ERROR,
                        'code' => 0,
                    ]],
                ];
            }

            $valid = $document->schemaValidate($resolvedSchemaPath, LIBXML_NONET);

            return $this->result($valid);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousInternalErrors);
        }
    }

    /**
     * @return array{valid: bool, errors: array<int, array{message: string, line: int, column: int, level: int, code: int}>}
     */
    private function result(bool $valid): array
    {
        $errors = array_map(
            static fn ($error): array => [
                'message' => trim($error->message),
                'line' => $error->line,
                'column' => $error->column,
                'level' => $error->level,
                'code' => $error->code,
            ],
            libxml_get_errors()
        );

        return ['valid' => $valid && $errors === [], 'errors' => $errors];
    }
}
