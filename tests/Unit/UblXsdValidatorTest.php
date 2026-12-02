<?php

use App\Services\Billing\Ubl\UblSchemaNotConfigured;
use App\Services\Billing\Ubl\UblXsdValidator;
use Tests\TestCase;

uses(TestCase::class);

it('validates XML against a local XSD schema', function () {
    $schema = tempnam(sys_get_temp_dir(), 'ubl-xsd-');
    file_put_contents($schema, <<<'XSD'
<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"
           targetNamespace="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
           xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
           elementFormDefault="qualified">
    <xs:element name="Invoice">
        <xs:complexType>
            <xs:sequence>
                <xs:element name="UBLVersionID" type="xs:string"/>
            </xs:sequence>
        </xs:complexType>
    </xs:element>
</xs:schema>
XSD);

    try {
        $result = app(UblXsdValidator::class)->validate(
            '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><UBLVersionID>2.1</UBLVersionID></Invoice>',
            $schema
        );

        expect($result['valid'])->toBeTrue()
            ->and($result['errors'])->toBe([]);
    } finally {
        @unlink($schema);
    }
});

it('returns schema diagnostics when XML does not comply with the XSD', function () {
    $schema = tempnam(sys_get_temp_dir(), 'ubl-xsd-');
    file_put_contents($schema, <<<'XSD'
<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"
           targetNamespace="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
           xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
           elementFormDefault="qualified">
    <xs:element name="Invoice">
        <xs:complexType>
            <xs:sequence>
                <xs:element name="UBLVersionID" type="xs:string"/>
            </xs:sequence>
        </xs:complexType>
    </xs:element>
</xs:schema>
XSD);

    try {
        $result = app(UblXsdValidator::class)->validate(
            '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><Unexpected/></Invoice>',
            $schema
        );

        expect($result['valid'])->toBeFalse()
            ->and($result['errors'])->not->toBeEmpty();
    } finally {
        @unlink($schema);
    }
});

it('rejects malformed XML without exposing parser warnings', function () {
    $schema = tempnam(sys_get_temp_dir(), 'ubl-xsd-');
    file_put_contents($schema, <<<'XSD'
<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"
           targetNamespace="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
           xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
           elementFormDefault="qualified">
    <xs:element name="Invoice" type="xs:string"/>
</xs:schema>
XSD);

    try {
        $result = app(UblXsdValidator::class)->validate('<Invoice>', $schema);

        expect($result['valid'])->toBeFalse()
            ->and($result['errors'])->not->toBeEmpty();
    } finally {
        @unlink($schema);
    }
});

it('requires the official SUNAT invoice schema to be configured and present', function () {
    config(['billing.sunat.invoice_xsd' => sys_get_temp_dir().'/missing-sunat-invoice.xsd']);

    expect(fn () => app(UblXsdValidator::class)->validate('<Invoice/>'))
        ->toThrow(UblSchemaNotConfigured::class);
});


it('rejects XML documents containing a DOCTYPE declaration', function () {
    $schema = tempnam(sys_get_temp_dir(), 'ubl-xsd-');
    file_put_contents($schema, <<<'XSD'
<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">
    <xs:element name="Invoice" type="xs:string"/>
</xs:schema>
XSD);

    try {
        $xml = '<!DOCTYPE Invoice [<!ENTITY name "unsafe">]><Invoice>&name;</Invoice>';
        $result = app(UblXsdValidator::class)->validate($xml, $schema);

        expect($result['valid'])->toBeFalse()
            ->and($result['errors'][0]['message'])->toContain('DOCTYPE');
    } finally {
        @unlink($schema);
    }
});
