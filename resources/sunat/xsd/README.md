# SUNAT UBL 2.1 XSD bundle

The official SUNAT XSD archive is intentionally not vendored in this repository.
Download **Archivo XSD - 2.1** from the SUNAT CPE *Guías y Manuales* page:

https://cpe.sunat.gob.pe/guias-y-manuales

Extract the complete archive into this directory and preserve every directory and
file name from the ZIP. The invoice schema is expected at:

`resources/sunat/xsd/maindoc/UBL-Invoice-2.1.xsd`

Do not copy only `UBL-Invoice-2.1.xsd`: it imports other UBL schemas by relative
paths, so the complete archive is required.

If the schema is stored elsewhere, configure `BILLING_SUNAT_INVOICE_XSD` with
the absolute or project-relative path to `UBL-Invoice-2.1.xsd`.

The application loads schemas from local disk only and disables network access
during XML and XSD parsing. Keep this directory read-only for the application
process in production.

The XSD validation endpoint checks XML structure only. It does not implement
SUNAT CPE business rules, catalog checks, digital signature validation or
submission to SUNAT.
