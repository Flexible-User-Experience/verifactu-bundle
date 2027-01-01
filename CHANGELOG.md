CHANGELOG
=========

1.1.0
-----
 
 * **BC break:** Drop PHP 8.2 support, which reached its end of life on December 31st, 2026: the bundle now requires PHP **8.3** or higher. Any application still running on PHP 8.2 can not install this release, and Composer keeps it on 1.0.0 until its PHP version is upgraded. Neither the public API nor the configuration of the bundle change
 * Require `josemmo/verifactu-php` **0.3.5**, which adds Guzzle 8 support (Guzzle 7.10 or higher is still allowed)
 * Keep `endroid/qr-code` at `^6.0` on purpose: its 6.1 release requires PHP 8.4 and its 6.2 to 6.4 ones require PHP 8.5, so raising the constraint would drop PHP 8.3 too while Composer already picks the newest release each PHP version supports
 * Require PHPUnit **12.5** & PHPStan **2.4** as development dependencies
 * Remove PHP **8.2** from the CI matrix, whose lowest dependencies baseline & PHP-CS-Fixer jobs now run on PHP 8.3
 * Upgrade the `actions/checkout` (v7) & `ramsey/composer-install` (v4) GitHub Actions, since the previous ones target the deprecated Node.js 20 runtime

1.0.0
-----
 
 * **BC break:** Generate the SIF statement of responsibility in the form the Art. 15.1 of the Orden HAC/1177/2024 sets, which the document did not follow: it now starts with the title "DECLARACIÓN RESPONSABLE DEL SISTEMA INFORMÁTICO DE FACTURACIÓN" in capitals with the data right after it (the "Emitida al amparo del artículo 13…" quote in between is gone) and renders the letters a) to l) in that order, each datum preceded by the text of its letter as the AEAT model statement words it ("1.a) Nombre del sistema informático a que se refiere esta declaración responsable:"), instead of opening with the producer (letters h, i & j) under short labels such as "NIF:" or "Versión:". The typology, composition, functionalities & installation characteristics make the letter d), the letters e) & f) answer "S - Sí" or "N - No" after `only_supports_verifactu` & `supports_multiple_taxpayers`, the producer data make the letters h) to j) and the letter k) carries the literal text of the Orden in place of the "DECLARA, BAJO SU RESPONSABILIDAD…" paragraph
 * **BC break:** The declared version moves from the `- **Versión:** 1.0.0` line to the value under the letter 1.c) (`**1.c) Identificador completo de la versión concreta del sistema informático a que se refiere esta declaración responsable:**`, a blank line, then the version), so any application reading the version back from the generated document by looking for `**Versión:**` no longer finds it and must look for the letter instead, e.g. with the `/\*\*1\.c\)[^*]*\*\*\s*(\S+)/u` pattern. Regenerate the stored documents too: the ones a previous release generated do not follow the Art. 15
 * **BC break:** Any application overriding `templates/statement_of_responsibility.md.twig` must port its copy, which now also receives the `country` variable
 * Add the letter g), missing so far: a system that only works as "VERI\*FACTU" declares that it makes no express electronic signature of its records, which the regulation deems signed once correctly remitted to the AEAT with a qualified electronic certificate (as the example 1 of the AEAT model statement does), while any other system lists the new `statement_of_responsibility.signature_types` config option, rendered as a "[PENDIENTE DE COMPLETAR]" marker and listed through the command error output while it is empty
 * Add the `statement_of_responsibility.vendor_type` config option (`entity` by default, or `person`) to word the letters h) to l) for a "razón social de la entidad productora" or for a "nombre y apellidos de la persona productora", which the Orden tells apart (note i of the AEAT model statement)
 * Replace the "Lugar, fecha y firma" section with the two data the letter l) asks for, each one preceded by its text: the full date (day, month & year, in that order) and the place (locality & country, in that order) the producer subscribes the statement on. The country comes from the new `--country` command option ("España" by default), e.g. "Amposta – España"
 * Remove the "Fdo.: ____" signature line and the "borrador" footer notice: the letter l) asks for no signature and the AEAT model statement carries none, so the command no longer tells to review the document "before signing" either
 * List the missing statement of responsibility config options in the order the document renders them and cite the Art. 15 of the Orden HAC/1177/2024 in that warning
 * Add PHP **8.6** & Symfony **8.2** to the CI matrix
 * Remove Xdebug from the Dockerized PHP development environment (`Dockerfile` & `compose.yaml`): it is not needed, and the PHP 8.6 official image could not build it anyway since it no longer ships `pecl`
 * Build the `mbstring` extension that PHPUnit requires in the Dockerized PHP development image whenever the official one does not bundle it anymore (PHP 8.6)

0.8.0
-----
 
 * Fix the QR code read back self-check being able to reject a perfectly valid QR code and take the whole invoice down with it: `buildQrCodeAsPngImage*()` threw an Endroid `ValidationException` whenever `khanamiryan/qrcode-detector-decoder` failed to decode the image it had just generated, and that decoder false negatives on valid `Medium` error correction level symbols that ZXing-C++ & any phone camera read, so a real invoice was left expedited & chained but with an unprintable PDF (the QR code is mandatory, there is nothing to degrade to) and its record never remitted to the AEAT
 * The public builders now **always** return their `ResultInterface`, and a failed read back is reported through an optional PSR-3 logger (`warning` level, `verifactu` Monolog channel) instead of aborting the build
 * Read the generated image back over several downscaled copies (250/200/300/150 px) instead of a single 300 px one, since whether that decoder succeeds depends on the scale it is handed rather than on the symbol: the very same image fails at 300 px and reads at 250 px. Over 465 realistic AEAT payloads the old single scale check rejected 8 valid codes (1 invoice in 58), the new ladder rejects none
 * Add the `qr_code.strict_validation` config option (`false` by default) to opt back into the hard failure, for whoever prefers a `ValidationException` over a warning
 * Keep the error correction level at `Medium`, as the AEAT technical specification requires and as the Art. 13 RD 1007/2023 statement this bundle generates declares: raising it to `Quartile` would have silenced these false negatives and left the SIF off-spec
 * Add `psr/log` as an explicit dependency, so far only pulled in transitively

0.7.0
-----
 
 * Add `AeatClientHandler::sendStoredCancellationRecord()` & `CancellationRecordFactory::stampCancellationRecordFromInterface()`, the annulment counterparts of the two methods 0.6.0 added for registration records: a SIF that records an annulment when it is decided and remits it afterwards had no way to stamp that record without sending it, nor to remit the stamped one, so an annulment could only be generated and remitted in the same call and left no record at all when the remission failed

0.6.0
-----
 
 * Add `AeatClientHandler::sendStoredRegistrationRecord()` to remit a registration record verbatim, keeping the hash & hashedAt values it was stamped with, which so far was only reachable through the requirement answer path (`sendRegistrationRecordsUponRequirement()`) and therefore only with a "RefRequerimiento" header: a SIF that generates the record when the invoice is issued and remits it afterwards, as Art. 7 RD 1007/2023 requires, had no way to remit THAT record, since `sendRegistrationRecord()` always re-stamps it and would hand the AEAT a different record than the one the chain, the stored XML copy and the invoice QR code were built from
 * Add `RegistrationRecordFactory::stampRegistrationRecordFromInterface()` to fix the hash & generation timestamp of a record without sending it anywhere, the other half of generating the record at issue time, which so far meant reaching for `makeValidatedRegistrationRecordModelFromDto()` and copying both values back onto the record by hand

0.5.0
-----
 
 * Add `statement_of_responsibility` config section (`composition`, `functionalities`, `installation_characteristics`, `typology` & `vendor_address`) to fill the Art. 13 RD 1007/2023 content that no AEAT record carries: the generated statement of responsibility only identified the producer by name & NIF and the system by name, code & version, so it missed the location data of the producer, the typology, composition & functionalities of the system and the characteristics of the installation (not even the configured `computer_system.installation_number` was printed), which made the document unusable as a "declaración responsable"
 * Render every missing statement of responsibility content as a "[PENDIENTE DE COMPLETAR]" marker naming the config option to fill and list the missing ones through the command error output, so the document stays clean on `--output` files & shell redirections
 * **BC break:** Generate the SIF statement of responsibility as a Markdown document (`templates/statement_of_responsibility.md.twig` replaces the removed `templates/statement_of_responsibility.txt.twig`), so any application overriding the template must port its copy
 * **BC break:** `GenerateSifStatementCommand` takes the statement of responsibility config array as its second constructor argument, so any manual instantiation of the service must pass it
 * Fix the mandatory "QR tributario:" label being rendered below the code in "No Veri*Factu" mode, where the law places it above the code and leaves it to whoever prints the invoice: the generated PNG now only carries the "VERI*FACTU" legend under the code in Veri*Factu mode and comes bare otherwise, instead of stamping a misplaced label that a caller drawing it right would duplicate

0.4.0
-----
 
 * **BC break:** `AeatClientHandler` takes the AEAT client config array as its first constructor argument, so any manual instantiation of the service must pass it
 * **BC break:** `QrCodeHandler` takes an `InvoiceIdentifierFactory` as its second constructor argument, so any manual instantiation of the service must pass it
 * **BC break:** Rename the unused `QrCodeHandler::QR_CODE_TOP_LEGAL_LABEL` constant to `QR_CODE_TRIBUTARY_LEGAL_LABEL`, which is now actually rendered in "No Veri*Factu" mode
 * Add `AeatClientHandler::sendRecords()` & `sendRecordsUponRequirement()` to send a batch mixing registration & cancellation records in a single AEAT API call, chaining across record types, since `AeatClient::send()` always accepted mixed remissions while the bundle forced two calls (and two 1000 record windows) for them
 * **BC break:** Every record after the first one of a batch must implement the new `ChainableRecordInterface` contract, otherwise the batch is rejected before anything is sent
 * Fix batch sending dropping the chaining it computes: the previous invoice identifier & hash of records 2..N were never written back to the entities (the record contracts only exposed `setHash()` & `setHashedAt()`) although the record hash is calculated over them, so those records could not be rebuilt from the persisted data and their `XmlRecordHandler` export or requirement answer failed the hash validation with an "Invalid hash" error
 * Add `AeatClientHandler::sendRegistrationRecordsUponRequirement()` & `sendCancellationRecordsUponRequirement()` to answer an AEAT requirement ("remisión por requerimiento") page by page with a per-call reference & "FinRequerimiento" flag, which so far could only be set through the static `aeat_client.requirement_reference` config option (changing the app configuration and clearing the cache between pages, and with no way to mark the closing page within the same process)
 * Send the records of a requirement answer verbatim, keeping their stored hash & hashedAt values instead of re-chaining & re-hashing them like a new remission does, since a requirement remits the records exactly as they were recorded
 * Add `AeatClientHandler::sendVoluntaryRemissionEndNotification()` to notify the AEAT of the end of the Veri*Factu voluntary remission ("baja de la remisión voluntaria") with an empty remission (`AeatClient::send([])`), which the batch size assert made unreachable until now, accepting a per-call end date & incident flag and restoring the configured header afterwards
 * Add `is_verifactu_mode` AEAT client config option to support SIFs operating in "No Veri*Factu" mode: the generated QR codes point to the AEAT `ValidarQRNoVerifactu` endpoint (`QrGenerator::setOnlineMode()`, never exposed until now, so far every QR code was built for the Veri*Factu endpoint) and the rendered PNG drops the `VERI*FACTU` legend, only lawful for invoices remitted under the voluntary remission
 * Add QR code generation without an AEAT response (`buildQrCodeAsPngImageFromRegistrationRecordInterface()`, `buildQrCodeAsPngImageFromRegistrationRecordDto()` & `buildQrCodeAsPngImageFromInvoiceIdentifierInterface()`): the QR code content only depends on the invoice identifier & total amount, so requiring an accepted response made it impossible to print the QR before submitting the record, to reprint an invoice without keeping its response or to generate it at all in "No Veri*Factu" mode
 * Add QR code URL builders (`buildQrCodeUrlFromRegistrationRecordInterface()`, `buildQrCodeUrlFromRegistrationRecordDto()`, `buildQrCodeUrlFromInvoiceIdentifierInterface()` & `buildQrCodeUrl()`) exposing `QrGenerator::fromInvoiceId()` & `QrGenerator::from()`, to render the code with any other writer (PDF, SVG) than the bundled PNG one
 * Document the QR code generation options & the "No Veri*Factu" mode in the README

0.3.0
-----
 
 * **BC break:** Add `getRegisteredItems()`, `getRejectedItems()`, `isAccepted()` & `getErrorDescription()` to the `AeatResponseInterface` contract, so any custom implementation of it must provide them too
 * Move the response reading rules into the bundle instead of leaving every consumer to rediscover them: which `ItemStatus` values count as registered (`AceptadoConErrores` does), that the envelope `ResponseStatus` does not tell which record of a batch failed, and that a response carrying no record is never an acceptance
 * Fix the README recommending to persist the record hash whenever the envelope status is `Correcto` or `ParcialmenteCorrecto`, which on a partially correct submission persists a refused record and chains the next invoice to a hash AEAT never stored
 * Document the batch flow to tell registered and refused records apart through `getRegisteredItems()` & `getRejectedItems()`

0.2.0
-----
 
 * Add Dockerized PHP development environment (`Dockerfile`, `compose.yaml` & `Makefile`)
 * Add `is_entity_seal_certificate` AEAT client config option to support entity seal certificates ("certificado de sello de entidad")
 * Add foreign recipients support ("IDOtro" destinatarios) with a new `ForeignFiscalIdentifierInterface` contract, DTO, transformer & factory
 * Add CancellationRecord support ("RegistroAnulacion") with a new `CancellationRecordInterface` contract, DTO, transformer, factory & `AeatClientHandler::sendCancellationRecord()` method
 * Add `representative`, `requirement_reference` & `voluntary_remission_end_date` AEAT client config options to support "Representante", "RemisionRequerimiento" & "RemisionVoluntaria" headers
 * Add batch sending support with automatic record chaining (`sendRegistrationRecords()` & `sendCancellationRecords()`, up to 1000 records per AEAT API call)
 * Add XML record storage support with a new `XmlRecordHandler` service to export sent records as standalone XML strings (keeping stored hashes) and import them back with tamper detection
 * Add AeatClientHandler, QrCodeHandler & AeatClientFactory unit tests to complete core services coverage
 * Add existence & readability assert for the configured PFX certificate file when the AEAT client is built (clear early failure instead of a cryptic send-time error)
 * Add a reusable `#[NifOrCif]` validation constraint asserting the Spanish NIF/CIF format on the fiscal identifier, invoice issuer & vendor NIF fields
 * Add per-InvoiceType test coverage proving F1, F2, F3 & R1-R5 registration records are fully supported
 * Add `flux:verifactu:generate-sif-statement` Symfony command to generate a draft SIF statement of responsibility document ("declaración responsable", Art. 13 RD 1007/2023) from the configured computer system, adding symfony/console as a new requirement
 * Require josemmo/verifactu-php **^0.3.4** to avoid silent FechaOperacion & RechazoPrevio loss on older releases
 * Migrate `phpunit.xml.dist` to the modern PHPUnit schema with native deprecation gate & Symfony bridge extension
 * Require phpunit/phpunit **^11.1** and symfony/phpunit-bridge **^7.3**
 * Apply sorted-config-arrays convention (sort `composer.json` packages & `Makefile` targets, enable Composer `sort-packages`)
 * Extract AeatClientFactory and expose the configured `AeatClient` as an injectable service
 * Require khanamiryan/qrcode-detector-decoder **^2.0.3** to avoid PHP 8.4 deprecation notices
 * Align require-dev caret constraints to the latest tested minors (friendsofphp/php-cs-fixer **^3.95**, phpstan/phpstan **^2.2** & phpunit/phpunit **^11.5**)
 * Bump Symfony requirements to the currently supported versions (**^6.4|^7.4|^8.1**) across `composer.json` & the CI matrix
 * Document the AeatClientHandler exception surface (AeatException, PSR ClientExceptionInterface, validation exceptions) in the README & the send methods @throws annotations
 * Align the root namespace to `FlexibleUx\VerifactuBundle\`: the bundle class is now `FlexibleUx\VerifactuBundle\FlexibleUxVerifactuBundle`, the config key & service ids use the `flexible_ux_verifactu` prefix and the command is renamed to `flexible-ux:verifactu:generate-sif-statement`
 * Improve README documentation
 * Assorted housekeeping (`composer.json` keywords reformat, `Makefile` bash alias, TODO updates)
 * Fix BreakdownDetailTransformer dropping surcharge (recargo de equivalencia) fields, breaking C18 regime invoices
 * Fix copy-pasted PHPUnit testsuite name
 * Fix Symfony 6.4 incompatibility in bundle configuration (`stringNode()` only exists since Config 7.2)
 * Fix unprocessable bundle configuration definition (boolean nodes cannot be required and have a default value at once) and cover it with a config definition test
 * Fix QR code validation always failing at the AEAT recommended 850px dimensions (the decode-back check now runs on a downscaled copy of the generated image)
 * Fix corrected & replaced invoice identifiers not being transformed to library models, which made rectificative (R1-R5) & substitutive (F3) invoices crash on export

0.1.6
-----
 
 * Add QrCode validation
 * Apply AEAT QR recommendations for dimensions & error correction level
 * Manage `hash` & `hashedAt` attributes update during `AeatClientHandler` sendRegistrationRecord method call
 * Improve README documentation

0.1.5
-----
 
 * Add QrCode handler
 * Add Json serialization for Aeat responses
 * Add AeatResponseDto test
 * Enable Symfony 8.0 compatibility

0.1.4
-----
 
 * Add more DTO unit tests
 * Add BreakdownDetail transformer
 * Add AeatResponse factory

0.1.3
-----
 
 * Improve AeatClientHandler sendRegistrationRecord method validations
 * Improve README
 * Add InvoiceIdentifier transformer
 * Add TODO

0.1.2
-----
 
 * Simplify AeatClientHandler
 * Add transformers to better responsibility split

0.1.1
-----
 
 * Add Validatable interface
 * Add RegistrationRecord factory
 * Add AeatClient handler

0.1.0
-----
 
 * Add first Proof-Of-Concept

---

[^sif]: **SIF** — *Sistema Informático de Facturación*.  
Certified invoicing software compliant with Spanish tax regulations.

[^csv]: **CSV** — *Código Seguro de Verificación*.  
Unique verification code returned by the Veri*Factu API to identify a registered invoice.
