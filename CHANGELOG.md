# Changelog

Developed and maintained by [IntrAgile Kft.](https://intragile.eu)

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project adheres to
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- `Validation\Peppol\Downloader`, used by `einvoicing-rules install`, retries transient failures
  (no connection, a timeout, an interrupted read, HTTP 429 or 5xx) up to three attempts in total,
  pausing 1 and then 2 seconds. Other failures stay final. The new optional constructor arguments
  `attempts` and `sleep` set the number of attempts and replace the pause, for example in tests.

## [1.3.0] - 2026-11-24

The Spanish VERI\*FACTU core: billing records, their fingerprint and chain, the QR link, the
record XML and its validation, plus two transports: a direct AEAT client (verified offline only)
and B2Brouter (verified live on its sandbox). VERI\*FACTU mode only; non-VERI\*FACTU mode is not
covered.

Verifactu live-verified on the B2Brouter sandbox (registered; hash and QR cross-checked); direct AEAT submission verified offline only — it needs a Spanish NIF and a qualified certificate

**Backward-incompatible change (PHP 8.6):** the public class constants
`Transport\Ksef\Auth\AuthTokenRequest::NAMESPACE` and `Transport\Ksef\Session\Upo::NAMESPACE` are
renamed to `XML_NAMESPACE`. PHP 8.6 deprecates class constants named `namespace`, and the old name
cannot be kept as an alias, because declaring it is what PHP 8.6 deprecates. This is the one
exception to Semantic Versioning in 1.3.0: replace `AuthTokenRequest::NAMESPACE` with
`AuthTokenRequest::XML_NAMESPACE` and `Upo::NAMESPACE` with `Upo::XML_NAMESPACE`.

### Added

- **Spain:** the VERI\*FACTU record model: `RegistrationDraft`/`RegistrationRecord`
  (`RegistroAlta`) and `CancellationDraft`/`CancellationRecord` (`RegistroAnulacion`) behind
  `BillingRecord`, with text-exact `Amount`, `TaxRate` and `RecordTimestamp`, `InvoiceId`,
  `ComputerSystem`, `TaxBreakdownLine`, `ChainLink`, `AltaOperation` and `AnulacionOperation`;
  `Nif` (DNI, NIE and CIF check characters), `VerifactuEnvironment`, `CertificateKind` and the
  AEAT code lists as enums (`InvoiceType`, `CorrectionType`, `TaxType`, `RegimeKey`,
  `OperationQualification`, `ExemptOperation`, `ForeignIdType`, `IssuedBy`, `GeneratedBy`).
- **Spain:** `RecordMapper` maps an EN 16931 `Invoice` to a registration draft. Spanish data the
  model does not carry comes from the `SpanishInvoice` extension with explicit overrides
  (`BreakdownOverride` per VAT category and rate, `EuroAmounts` for invoices not in euro); a
  draft that cannot be built is refused with `MappingRefused`, which lists every problem.
- **Spain:** `Fingerprint` computes the SHA-256 `Huella` over the exact text written into the
  record, and `Chainer` links each record to the previous one; both are proven by AEAT's official
  hash test vectors and by four live records from the B2Brouter sandbox.
- **Spain:** the `ChainStore` contract, with a chain key per issuer NIF, installation number and
  environment (`ChainKey`), a seed for chains that continue outside the library, a refusal of
  records that do not link to the current head (`ChainConflict`), and `InMemoryChainStore`.
- **Spain:** `VerifactuQr` builds the AEAT verification URL of a registration record and renders
  it as a `QrCode` for the existing QR renderer.
- **Spain:** `RecordWriter` and `SubmissionWriter` write records and `RegFactuSistemaFacturacion`
  submissions (with an optional XML Schema check); `RecordReader` reads a record back keeping the
  literal text of every hashed field, so a foreign record's fingerprint can be recomputed.
- **Spain:** `VerifactuValidator` validates records and submissions against the official XML
  Schemas and the published AEAT business rules (`VerifactuRules`, 24 rules).
- **Spain:** `vendor/bin/einvoicing-rules install spain --dir=DIR [--from=DIR]` and
  `check spain --dir=DIR`, and `composer fetch-official -- --spain`. The AEAT XML Schemas, WSDL,
  error catalogue and the W3C xmldsig schema are downloaded and checked against committed SHA-256
  sums, never bundled.
- **Spain:** issuer contracts for runtime issuer data: `VerifactuIssuerResolver`,
  `IssuerContext`, `InMemoryIssuerResolver` and the `AeatCredentials` value object.
- **Spain:** `AeatClient` submits VERI\*FACTU records to the AEAT SOAP service and looks them up
  (`submit()`, `lookup()`). Mutual TLS runs through the PSR-18 client, with the certificate loaded
  from PEM or PKCS#12 (`ClientCertificate`, `MaterializedCertificate` with options for Guzzle,
  Symfony HttpClient and PHP streams) and `CaBundle` checking for the FNMT root. Responses map to
  `SubmissionResponse`, `RecordResponse` and `RecordStatus`, with one `RecordOutcome` per record
  and duplicate detection; `AeatErrors` classifies every AEAT error code by scope, category and
  action; `FlowControl` applies the AEAT wait time per installation (`ThrottleKey`,
  `ThrottleState`) and groups records by issuer into batches of at most 1,000. Verified offline
  only, against responses constructed from the AEAT schemas and examples; no AEAT endpoint has
  been called.
- **Spain:** `B2BrouterVerifactu` issues Spanish invoices through B2Brouter's VERI\*FACTU service,
  finds an issued invoice by number, reads its tax report back (`TaxReport`, with the record XML,
  fingerprint and QR image) and waits for registration with bounded polling (`VerifactuPolling`).
- **Spain:** `VerifactuCrossCheck` checks a B2Brouter tax report in five steps: the record against
  the XML Schema, its fingerprint, its link to the previous report, its content against the record
  our own engine maps from the invoice (with documented known divergences reported as such), and
  its QR code (decoded with `ChillerlanQrDecoder` when available). `CrossCheckResult` fails or
  only reports by `CrossCheckMode`.
- **Spain:** live tests against the B2Brouter Spanish sandbox (group `b2brouter-spain-live`,
  excluded by default): chained invoices, an exempt invoice and a credit note, each issued,
  registered and cross-checked in all five steps.
- **Spain:** documentation: `docs/countries/SPAIN.md` (legal basis and dates, what is verified and
  what is not covered, installing the official files, the mapping and overrides, the chain, the QR,
  validation, sending to the AEAT and through B2Brouter, the *declaración responsable*, testing),
  a VERI\*FACTU section in `docs/TRANSPORT.md`, the D2e runs in `docs/VERIFICATION.md`, and the
  Spain entries of both READMEs. A test checks that every document stating the release label
  quotes it word for word.

### Changed

- **Validation:** `LocalRuleInstaller::installFiles()` installs a pinned set of files that each
  have their own download URL, without compiling anything. `MessageType` has the new case
  `Verifactu`.
- **QR:** `QrCode`, `QrRenderer` and `ChillerlanQrRenderer` describe a verification link in
  general (KSeF or VERI\*FACTU); their exception messages no longer name KSeF. The `Secret`
  credential holder's serialization message no longer names KSeF either.
- **Composer:** the description names Spanish VERI\*FACTU billing records, the keywords gain
  `verifactu`, `aeat` and `spain`, and the `main` branch alias of the core and the three rule
  packages is `1.3.x-dev`.
- **Composer:** the `suggest` entries say that `chillerlan/php-qrcode` also decodes the
  B2Brouter VERI\*FACTU QR images and that Guzzle or Symfony HttpClient also serve as the client
  for the AEAT mutual-TLS connection.
- **PHP 8.6 (public API):** the class constants `Transport\Ksef\Auth\AuthTokenRequest::NAMESPACE`
  and `Transport\Ksef\Session\Upo::NAMESPACE` are renamed to `XML_NAMESPACE`, because PHP 8.6
  deprecates class constants named `namespace`; code that reads them must use the new name. Two
  internal constants are renamed the same way, and a test keeps the name out of `src/`.
- **CI:** the `tests` job also runs on PHP 8.6, and the `next-versions` job moves to the PHP 8.7
  nightly. The `oracle` job stays on PHP 8.3 to 8.5, because the SaxonC-HE 13.1.1 PHP extension
  does not compile against PHP 8.6.
- **France:** an accepted Flux 10 deposit is now live-verified on the B2Brouter sandbox
  (2026-11-24, ledger state `new`); FRANCE.md and VERIFICATION.md no longer list it as
  offline-only.

## [1.2.0] - 2026-11-23

1.2.0 adds the French e-invoicing reform and Polish KSeF. There is no 1.1.0: the French work
planned for 1.1 ships in this release together with Poland.

Verification: the KSeF transport is live-verified on KSeF TE (API 2.10 RC); DEMO and PRODUCTION
are not verified. The French flows are live-verified on B2Brouter sandbox and staging accounts;
an accepted Flux 10 deposit is not live-verified yet (the request and B2Brouter's 422 refusal
without a DGFiP e-reporting configuration are). See [docs/VERIFICATION.md](docs/VERIFICATION.md).

### Added

- **France:** `FranceValidator` validates French invoices against the FNFE-MPE France_RFE rules
  1.4.0.04: UBL and CII (EN 16931 and EXTENDED-CTC-FR) with `validate()`, and the CII of Factur-X
  BASIC WL, BASIC, EN 16931 and EXTENDED with `validateFacturX()`. The chain (XML Schema, then the
  rule sets in order) is chosen by the specification identifier (BT-24). Factur-X MINIMUM and
  XRECHNUNG documents are refused; CDAR and Flux 10 documents are refused with a pointer to
  `CdarValidator` and `Flux10Validator`. French Factur-X EXTENDED runs FNFE's patched copy of the
  Factur-X EXTENDED rules.
- **France:** `vendor/bin/einvoicing-rules install france --dir=DIR [--from=DIR]` and
  `check france --dir=DIR`. The France_RFE files are not redistributable, so they are downloaded
  at a pinned commit (or read from a checkout), checked against committed SHA-256 sums and
  compiled locally into seven rule sets, with the FNFE XML Schemas copied next to them.
- **France:** French data on the model and in the writers and readers: `France::mark()` and
  `France::processControl()` (billing framework as BT-23, profile as BT-24), `BillingFramework`,
  `FrenchProfile`, `Siren` and `Siret` identifiers, notes for the mandatory mentions
  (`recoveryFeeNote()`, `latePaymentPenaltyNote()`, `earlyPaymentDiscountNote()`,
  `treatmentNote()`, `singleVatGroupNote()`), and the `FrenchInvoice` extension, which the UBL
  and CII readers attach when BT-23 is a French billing framework or BT-24 is EXTENDED-CTC-FR.
- **France:** EXTENDED-CTC-FR line data in UBL, CII D22B and Factur-X EXTENDED: `FrenchLine`
  (parent line, DETAIL sub-type, `LineSeller`, line preceding invoice, `LineDelivery`, line VAT
  data, further object identifiers) on invoice lines, and GROUP and INFORMATION lines as
  `InformationalLine`, held by `FrenchInvoice` outside the invoice lines and the totals, with an
  explicit line order.
- **France:** `FrenchGuard`, run by `UblWriter`, `CiiWriter` and the Factur-X writer before a
  French invoice is written: the French decimal limits (amounts 2, quantities 4, prices 6, VAT
  rates 2) and the EXTENDED-CTC-FR line structure. `UblWriter` refuses a line amount with VAT
  (EXT-FR-FE-184), which UBL cannot carry, and a line VAT point date code without a line period;
  `FacturXXmlWriter` refuses an EXTENDED-CTC-FR invoice for any profile but EXTENDED.
- **France, lifecycle:** CDAR D22B lifecycle messages (CDV) for the 23 invoice statuses (200 to
  214, 220, 221, 224 to 228, 501): the `LifecycleMessage` model with `LifecycleStatus`,
  `StatusReason`, `RequestedAction` and the other code lists, `Lifecycle` factories
  (`deposited()`, `rejected()`, `refused()`, `collected()`, `status()`) with the FNFE message
  identifier pattern, `InvoiceReference::of()`, `CdarWriter` and `CdarReader` (French local time;
  public-portal codes of other flows refused). `Collection::allocate()` splits a payment over the
  VAT rates for status 212 (Encaissée) as `CollectedAmount` values.
- **France, e-reporting:** Flux 10 transmissions: `EReport` with `TransactionsReport` (invoices
  one by one, `DailyTransactions`) or `PaymentsReport` (`InvoicePayment`, `DailyPayments`),
  `Declarant`, `ReportPeriod` (decade, month, two months) and `Flux10Writer`, which writes
  invoices straight from the `Invoice` model. `B2cAggregator` groups B2C sales per day, currency
  and category (with an optional line classifier); `PaymentAggregator` builds the payment blocks.
- **France, routing:** `Router` decides offline between e-invoicing, per-invoice and aggregated
  e-reporting and the payment reporting (`RoutingDecision`, `Channel`, `PaymentReporting`,
  `RoutingRule` with its legal basis), with the directory behind the `Annuaire` interface and a
  fixed `StaticAnnuaire`.
- **France, transport:** `B2BrouterFrance` sends French invoices through B2Brouter as
  *plateforme agréée* (`send()` of a `FrenchDocument`: UBL and CII under the French CIUS, UBL
  EXTENDED-CTC-FR, Factur-X BASIC, EN 16931 and EXTENDED, with the type detected from BT-24 as
  `FrenchDocumentType`), reads
  their state as a `PlatformStatus` with the French `LifecycleStatus` (`lifecycle()`), answers
  received invoices with a `BuyerResponse` (`respond()`: 204, 205, 206, 207, 210, 211) and records
  payments (`recordPayment()`). B2Brouter emits the lifecycle messages (CDV) itself; the library
  maps its states to statuses, and both 205 and 206 read back as `Approved`. `B2BrouterFrance` is
  not a `Transport`.
- **France, transport:** Flux 10 deposits through B2Brouter: `depositEReport()` and
  `depositReport()` return an `EReportDeposit` (idempotent per key, by default the SHA-256 of the
  file), and `eReportStatus()` reads the `LedgerState`. Depositing own files and B2Brouter's native
  e-reporting are exclusive per account.
- **France, routing:** `B2BrouterAnnuaire`, a live `Annuaire` through B2Brouter's French directory
  (`status()`, and `lookup()` by SIREN, SIRET or electronic address returning an `AnnuaireEntry`).
  `FR_ASSUJETTI_UNKNOWN` reads as `Unknown`, so the router keeps the e-invoice; `status()` ignores
  spaces in the SIREN. A cold lookup answered 202 may block for about 9 s, and a hanging one for one
  HTTP timeout; a refused key or identifier throws instead of reading as `Unknown`. Live-tested on
  the B2Brouter sandbox, as are sending, the lifecycle, a buyer approval and a payment (with a
  French sandbox account); an accepted Flux 10 deposit is tested offline only.
- **Peppol transport, webhooks:** `WebhookEvent::$lifecycleStatus` (default `null`).
  `B2BrouterWebhook` sets it from `data.state` for `issued_invoice.state_change` and
  `received_invoice.state_change`, and reads `ledger.state_change` as an event of kind `Other`
  whose document id is the ledger id.
- **Validation:** `CdarValidator` and `Flux10Validator` check lifecycle messages and Flux 10 files
  against the FNFE schemas and rule sets and return a `MessageValidationReport` (with
  `MessageType`), which has the same findings API as `ValidationReport`.
- **Validation engine:** prefixed variable names, `title` and `p` in patterns,
  `xsl:exclude-result-prefixes` on the schema, node sequence types (`element()`, `element()?`,
  `node()?`, `item()*`) on function parameters, variables and results, a filtered parenthesised
  union at the start of a match pattern, and compile options that take a missing rule id from a
  leading `[CODE]` in the message or hash a whitespace-normalised test. CEN, Peppol, XRechnung and
  Factur-X verdicts are unchanged.
- **Model:** `InvoiceLine::extensions()`, `withExtension()` and `withExtensions()`: an extension
  bag per invoice line, as on `Invoice`.
- **Documentation:** [docs/countries/FRANCE.md](docs/countries/FRANCE.md), including sending
  through B2Brouter.
- **Poland:** `Fa3Writer` writes invoices as Polish structured invoices FA(3), schema 1-0E (KSeF),
  and `Fa3Reader` reads them into the model, listing unmapped elements in `ignored`. The Polish
  data EN 16931 does not carry is in the `PolishInvoice` and `PolishLine` extensions: invoice kind
  (VAT, KOR, ZAL, ROZ, UPR, KOR_ZAL, KOR_ROZ), annotations, Polish party data, third parties,
  correction data with state-before rows held in storno form, synthetic bucket lines for invoices
  without rows, partial advances, settled advance invoices, the order of an advance invoice, the
  VAT in PLN supplied by the issuer, charges and deductions (`Rozliczenie`), payment form and bank
  accounts, footer, transaction terms, and verbatim fragments for the transport, authorised party
  and attachment blocks. A writer guard refuses, in one exception, the model values FA(3) cannot
  carry and the combinations the FA(3) rules reject, and the writer validates its own output with
  the bundled schema and the fatal FA(3) rules before returning it; a test keeps every model
  property the writer reads classified as written, carried or refused. EN 16931 text terms without
  an FA(3) element, including the amount of each of several line allowances, are written as
  additional descriptions with fixed keys (`Fa3Format::DESCRIPTION_KEYS`) and read back.
  One-stop-shop lines (`PolishLine::$ossRate`, `P_13_5`) are written and read; rows without a rate
  code (`P_12`) are read and written back without one; taxi lump-sum invoices (`P_13_4`) are read
  but refused on write, because the brochure ties no rate code to that summary.
- **Poland:** code lists `InvoiceKind`, `VatRateCode` (P_12), `VatBucket` (P_13), `Gtu`,
  `Procedure`, `PaymentForm`, `ThirdPartyRole`, `MarginScheme`, `ExemptionBasis`,
  `CorrectionEffect` and `TaxpayerStatus`.
- **Poland:** `Fa3Validator::create()->validate()` checks an FA(3) invoice against the bundled
  official FA(3) XSD (four Ministry of Finance files, byte-identical to CIRFMF/ksef-api
  `d4460b6`, MIT, resolved offline) and the 21 rules of `Fa3Rules` (`PL-FA3-01` to `PL-FA3-21`),
  each citing its page of the FA(3) brochure of August 2026, and returns a
  `MessageValidationReport`. Format verified offline; no official executable reference exists.
- **Poland:** offline helpers `Nip` (pattern, normalisation and check digit), `KsefNumber` (35
  characters with the CRC-8 checksum), `VerificationLink` (the KOD I verification link from the
  exact invoice bytes) and `KsefEnvironment` (TEST, DEMO, PRODUCTION base URLs).
- **Poland:** `KsefTransport` sends FA(3) invoices to KSeF through the KSeF API 2.0 and reads the
  inbox. Authentication with a certificate (XAdES-BES signature built on DOM and OpenSSL, RSA or
  ECDSA, `CertificateCredentials`) or a KSeF token (`TokenCredentials`), access-token refresh with
  a full re-authentication when KSeF refuses it, and the Ministry of Finance public keys fetched
  once and again after a rotation (`ContextIdentifier`, `KsefConfig` with bounded polling).
  `send()` validates a raw FA(3) file (or writes an `Invoice`) and sends it encrypted in the
  instance's online session, opened lazily and replaced before it expires; `status()`,
  `invoiceStatus()`, `awaitFinal()` (KSeF status and KSeF number, mapped to `DeliveryStatus`),
  `upo()` (`Upo` keeps the raw receipt, parses it and validates it against the bundled UPO 4-3
  schema; the Ministry of Finance signature is not verified) and `close()`. A session KSeF closed
  early (error 21180) is forgotten, so the next send opens a new one.
- **Poland:** `KsefTransport::isSameDocument()` proves that the original a duplicate (status 440)
  names is the file that was resent, by comparing the original's UPO `SkrotDokumentu` with the
  file's SHA-256; KSeF itself detects a duplicate by seller NIP, invoice type and `P_2`, so a 440
  alone proves only that the number exists. Any exception means "not provable now, retry later".
  New: `upoByKsefNumber()` and `KsefInvoiceStatus::$originalSessionReferenceNumber`. Live-verified
  on TE.
- **Poland:** batch sessions: `sendBatch()` zips, splits (`KsefConfig::$batchPartBytes`, 100 MB by
  default), encrypts and uploads the invoices, with `batchStatus()` and `awaitBatch()`
  (`BatchResult`). The whole package is held in memory.
- **Poland:** receiving: `pending()`, `fetch()` and `acknowledge()` (`InboundSource`) over a
  PermanentStorage high-water-mark cursor kept in a `KsefCursorStore` (`InMemoryCursorStore`), in
  90-day query chunks, with `resetInbox()`. One `pending()` call reads at most 10 metadata pages,
  within KSeF's 20 metadata queries per hour; a 429 after the first page narrows the stored window
  to the last listed invoice before `RateLimited` is thrown, so the cursor keeps progressing.
  `export()` (`KsefExport`, `ExportResult`) downloads, checks, decrypts and unzips export packages,
  continuing a truncated package for up to 10 rounds; a part larger than the `HttpClient` reads is
  refused before any download (parts reach 50 MB: build the client with `maxResponseBytes` of at
  least `KsefExport::MAX_PART_BYTES`).
- **Poland:** `tokens()` (`KsefTokens`): generate, read, approve and revoke KSeF tokens through the
  rev2 token API (missing on PRODUCTION, API 2.9, until 2.10 reaches it).
- **Poland:** KSeF errors mapped to the transport exceptions, reading every error code of an
  answer. A GET refused with 429 is repeated at most 3 times within 60 seconds per HTTP request;
  any request refused with HTTP 401 (or 21301/21304 in a 4xx answer) is repeated once with a
  renewed access token, and a session open, export start or KSeF-token authentication refused with
  21470 once with a fresh key list. Both follow a refusal KSeF did not process; nothing else is
  repeated, and an invoice send that failed without an answer is never resent. Credentials, keys
  and tokens are kept out of exception messages, exception chains and debug output and refuse
  serialization.
- **Transport:** `HttpClient::maxResponseBytes()` reports the client's response size cap.
- **Poland:** test helpers for KSeF TE: `SelfSignedCertificate` (seal and personal certificates for
  synthetic NIPs) and `KsefTestData` (the `/testdata` endpoints, refused outside TE), and the live
  test group `ksef-live`, which needs no secrets. Live-verified on KSeF TE (API 2.10 RC): the group
  passed in full with its first 14 tests on PHP 8.5 and on PHP 8.3 (2026-11-21), and with the 9
  offline-mode tests added (23 of 23) on PHP 8.5 and on PHP 8.3 (2026-11-22). DEMO and PRODUCTION
  not verified.
- **Poland, offline mode:** `send()` and `sendBatch()` take `$offline` for invoices issued outside
  KSeF. `KsefInvoiceStatus::$invoicingMode` and `InvoiceMetadata::$invoicingMode`
  (`InvoicingMode::Online|Offline`, null when absent) report KSeF's own classification, and
  `InvoiceMetadata::$hashOfCorrectedInvoice` the corrected invoice of a technical correction. KSeF
  may report Offline for an invoice sent without the flag (live on TE: an online send dated the day
  before); the library makes no prediction of its own. Write an offline invoice once and pass the
  same FA(3) string to `KsefQrCodes::offline()` and `send()` (or set `PolishInvoice::$createdAt`),
  so the bytes in KSeF match the printed QR codes.
- **Poland, offline mode:** `OfflineDeadlines::for()` computes the sending deadline of an offline
  invoice (`OfflineMode`: Offline24, Unavailability, Failure, TotalFailure) as an `OfflineDeadline`
  with a `DeadlineReason`: the next working day after the issue date or after an unavailability,
  the 7th working day after a failure, a failure announced while the invoice is pending replacing
  the deadline, no deadline while a failure runs, and no duty after a total failure.
  `PolishWorkingDays` gives the Polish working days for 2025 to 2099, with 24 December a holiday
  from 2025 (Dz.U. 2024 poz. 1965). A calculation aid, not legal advice; tested offline, including
  the example of the Ministry of Finance documentation.
- **Poland, Latarnia:** `Latarnia` reads the public KSeF availability service of TE and PRODUCTION
  (DEMO has none and throws): `status()` (`LatarniaStatus`, `KsefAvailability`) and `messages()`
  (`LatarniaMessage`, `LatarniaMessageType`). `OutageEvents::fold()` turns the messages into the
  `Outage` list `OfflineDeadlines` takes. Live-verified on the TE Latarnia (shape only, TE serves
  stale sample events); PRODUCTION is tested with canned answers only.
- **Poland, KSeF certificates:** `KsefTransport::certificates()` (`KsefCertificates`): `limits()`,
  `enrollmentData()`, `enroll()` of Offline and Authentication certificates, `retrieve()`, `query()`
  and `revoke()`. The key is generated locally (EC P-256 by default, or RSA-2048), the CSR carries
  exactly the subject KSeF reports and is DER-encoded in PHP, and the private key is returned once
  in `EnrolledCertificate`, which keeps it out of debug output and refuses serialization. A
  configuration with a KSeF token is refused before any request, as KSeF refuses enrolment after
  token login. Live-verified on TE, including a XAdES login with an EC Authentication certificate.
- **Poland, QR codes:** `CertificateVerificationLink` builds and signs KOD II (EC as IEEE P1363,
  RSA as RSASSA-PSS), refusing a key that does not match the certificate, an Authentication
  certificate and a certificate not valid on the issue date. `KsefQrCodes::online()` and
  `offline()` return the links with their captions (`QrCode`: the KSeF number or OFFLINE, and
  CERTYFIKAT). `QrRenderer` with `ChillerlanQrRenderer` draws them as SVG or PNG with the caption,
  using the optional `chillerlan/php-qrcode` ^5 (new in `suggest`). EC and RSA links live-verified
  on `qr-test.ksef.mf.gov.pl`; rendering tested offline.
- **Poland, technical correction:** `sendTechnicalCorrection($corrected, $rejectedXml)` sends the
  correction of a rejected offline invoice and computes the rejected file's hash itself, because
  KSeF accepts a hash it has never seen; identical files are refused locally. A second correction of
  the same invoice (KSeF error 21166) is thrown as `DocumentRejected`. Live-verified on TE. A
  correction of an invoice KSeF accepted (error 21167) is also thrown as `DocumentRejected`
  (tested offline).
- **Poland, inbound ids:** `KsefTransport::pending()` returns the id of a received invoice as
  `<KSeF number>@<PermanentStorage date, UTC>`, so `fetch()` in a fresh worker spends no metadata
  query (live-verified on TE). A plain KSeF number is returned only when the current read no
  longer lists an invoice still open in the stored window; plain ids fetch too, at one metadata
  query, and `acknowledge()` accepts both forms. Deduplicate by `KsefTransport::ksefNumberOf($id)`.
- **Documentation:** [docs/countries/POLAND.md](docs/countries/POLAND.md), including sending
  and receiving through KSeF, offline mode and deadlines, KSeF certificates, QR codes and technical
  corrections.

### Changed

- **Readers and writers:** `UblReader` and `CiiReader` now mark an invoice as French (attach
  `FrenchInvoice`) when BT-23 is a French billing framework code (B1, S1, M1 …) or BT-24 is the
  EXTENDED-CTC-FR identifier, and writing such an invoice applies the French decimal limits of
  `FrenchGuard`. An invoice read before with more decimals than those limits is now refused when
  written.
- **CII:** `CiiWriter` targets UN/CEFACT D22B by default and writes every preceding invoice
  reference (BG-3) as its own `ram:InvoiceReferencedDocument`. `new CiiWriter(CiiVersion::D16B)`
  keeps strict D16B, which refuses more than one. An invoice whose specification identifier
  (BT-24) starts with the XRechnung CIUS is always written as D16B. Output for invoices with at
  most one BG-3 is unchanged.
- **Validation:** `Validator::validateInvoice()` refuses an EXTENDED-CTC-FR invoice for every
  syntax, because the EN 16931 rules do not cover its GROUP and INFORMATION lines; validate it
  with `FranceValidator::validate()`.
- **Validation:** `SchemaValidator::validate()` and `FileOnlyEntityLoader::run()` take an optional
  map of absolute URI prefixes to local directories (`$localPrefixes`, default `[]`, behaviour
  unchanged), so a schema with an absolute import resolves to a bundled copy without network
  access. `MessageType` has the new case `Fa3`.
- **Dependencies:** `phpseclib/phpseclib` (^3.0.47, for RSA-OAEP with SHA-256 on every PHP version)
  and `ext-openssl` are now required. `ext-zip` moved from the development requirements to
  `suggest`: KSeF batch sessions and exports need it. `MessageType` has the new case `Upo`.

## [1.0.2] - 2026-11-17

### Fixed

- Validation no longer aborts with a `TypeError` when a rule evaluates a descendant step from an
  element (for example `..//cbc:Note`) and no element of that name occurs anywhere in the
  document; the step now yields an empty sequence.

## [1.0.1] - 2026-11-16

### Changed

- **B2Brouter:** XRechnung 3.0 documents are sent without configuration. `B2BrouterConfig` now
  maps the five XRechnung 3.0 Peppol document types (UBL invoice, UBL credit note, CII invoice and
  both Extensions) to their B2Brouter codes by default; a configured `$documentTypeCodes` map
  still takes precedence. All five were sent to the B2Brouter sandbox and reached the delivered
  state.

### Fixed

- The PHP 8.6 early-warning CI job checked a `composer.json` it had rewritten itself, and a test
  expected a file name in a PHP warning that PHP 8.6 no longer includes. The suite now passes on
  PHP 8.3 to 8.6.
- Dependabot no longer tries to update the in-repository rule packages, which made its Composer
  update run fail.

### Internal

- Removed dead code from the e-invoice.be signed-URL host check; behaviour is unchanged.

## [1.0.0] - 2026-11-16

### Added

- **Peppol transport:** the B2Brouter driver: `B2BrouterConfig`, `B2BrouterTransport` (import and
  send in one request, delivery status, unacknowledged received invoices, fetch with SBDH
  unwrapping, acknowledgement) and `B2BrouterWebhook` (`X-B2Brouter-Signature` over
  `"<t>.<raw body>"`, timestamp tolerance opt-in). BIS Billing 3.0 invoices and credit notes are
  sent by default; other document types need a configured B2Brouter document type code. The API
  version `2026-06-26` is pinned. Opt-in sandbox test group `b2brouter-live`. Observed in the
  sandbox: an unregistered-recipient failure is reported only in the `errors` list, without an
  error code, and maps to `recipient_not_found`; `status()` reports the `errors` list when
  `error_message` is empty.
- **Peppol transport:** the e-invoice.be driver: `EInvoiceBeConfig`, `EInvoiceBeTransport` (upload
  and send of BIS Billing 3.0 UBL only, delivery status with the timeline's failure note, inbox
  listing back to a configurable look-back, download from the signed URL without the API key,
  local-only acknowledgement) and `EInvoiceBeWebhook`, which verifies `X-Signature` over the
  canonical JSON string of the event (`CanonicalJson`, Python `json.dumps(sort_keys=True)`; a
  number with a fraction fails closed). Opt-in sandbox test group `einvoicebe-live`, which needs
  `EINVOICEBE_SANDBOX_CONFIRMED=1`. A signed download URL is fetched over https only, from
  `*.r2.cloudflarestorage.com` only (the host observed in the sandbox).
- **Peppol transport:** provider-neutral webhooks in `IntrAgile\EInvoicing\Transport\Webhook`:
  the `WebhookParser` interface (`parse()`, `verify()`), `WebhookEvent` and `WebhookKind`
  (`DocumentReceived`, `DeliveryChanged`, `Other`). `RecommandWebhook`, `B2BrouterWebhook` and
  `EInvoiceBeWebhook` implement it. Webhooks are verified offline against each provider's
  documented scheme (e-invoice.be also against its published test vector); webhooks were not
  live-tested.
- **Peppol transport:** the `InboundSource` contract states that consumers de-duplicate on the
  document id, because a provider that cannot record acknowledgements lists a document again.
- **Documentation:** a section per driver in `docs/TRANSPORT.md` and a driver table in the README.
  Recommand is live-tested on the Peppol test network; B2Brouter and e-invoice.be are live-tested
  against the provider sandbox (simulated network). Storecove is planned.
- **Documentation:** `docs/VERIFICATION.md` with the results of the offline release gate (KoSIT
  1.6.3, the official Factur-X 1.09.2 Schematron through SaxonC, veraPDF 1.30.3), of the live
  runs and of the import into Lexware Office; `docs/countries/DE.md`, the Germany country
  document; a `CHANGELOG.md` in each rule package.
- **Testing:** the opt-in groups `release-artefacts` and `release-gate` build and check the
  release invoices (XRechnung and ZUGFeRD) with the official validators; the live groups
  `recommand-live`, `b2brouter-live` and `einvoicebe-live` redact every configured secret and
  refuse a production account.
- **Peppol transport:** XRechnung over Peppol. `OutboundDocument::fromXml()` sends XRechnung 3.0
  (CIUS: UBL Invoice, UBL CreditNote and CII) and the XRechnung 3.0 Extension (UBL Invoice and
  CII) under their own Peppol document types (`XRechnungPeppol`, Peppol Code Lists v9.7), and
  reads the CII routing data from BT-34, BT-49, BT-40 and BT-23. The XRechnung CVD (no Peppol
  document type) and the deprecated UBL Credit Note Extension are refused.
  `OutboundDocument::fromInvoice()` takes an optional `Syntax`; CII is allowed only for an
  XRechnung invoice.
- **Validation:** the `DocumentValidator` interface (`validate(string $xml): ValidationReport`),
  implemented by `Validator`, `XRechnungValidator` and `FacturXValidator`, and
  `PeppolPayloadValidator`, which routes a document by its root element and specification
  identifier (BT-24) to the Peppol BIS rules or to `XRechnungValidator`. Without
  `intragile/einvoicing-rules-xrechnung`, an XRechnung document throws `RulesNotInstalled` naming
  the composer command.
- **Peppol:** `IntrAgile\EInvoicing\Peppol\PeppolDocumentTypes` (`@internal`, outside the BC
  promise), the one document-type resolver that sending and validation share, and
  `PeppolBis3::CUSTOMIZATION`.
- **Transport:** `HttpClient` takes the secrets to redact as a fifth constructor argument and
  through `withSecrets()`, and `send()` takes a per-request `$maxBytes` that can only lower the
  cap; `RecommandConfig::MIN_CREDENTIAL_LENGTH` and `RecommandConfig::redactingClient()`;
  `SmpClient::DEFAULT_MAX_BYTES`; `EnvelopeReader::isEnvelopeStream()`.
- **Validation:** `DynamicError::$ruleSet` names the rule set that raised the error
  (`"<id> <version>"`).
- **PDF:** `PdfDocument::skippedObjectStreams()` counts the object streams skipped while an
  index is reconstructed.
- **Rule installer:** `PartialInstall::$backupPaths` lists the backups left in the rules folder.
- **Documentation:** a test compiles every PHP sample of the READMEs and `docs/*.md` and runs the
  main ones (`tests/Docs/CodeSamplesTest.php`); a versioning policy in the README of every package.
- ZUGFeRD / Factur-X 1.0 for the profiles MINIMUM, BASIC WL, BASIC, EN 16931, EXTENDED and
  XRECHNUNG: `FacturXXmlWriter` writes the profile XML reduced to what the profile allows,
  `FacturXPdfWriter::embed()` embeds it into a PDF/A you supply by an incremental update (embedded
  file, `/AF`, XMP, trailer `/ID`, sRGB output intent), `FacturXPdfReader` extracts it, and
  `FacturXValidator` validates it (XML Schema first, then Schematron, which still runs after an
  XSD failure). The PDF is not converted to PDF/A: an input that declares no PDF/A part gets a
  warning, or `NotPdfA` in strict mode. Reading MINIMUM and BASIC WL into the model throws
  `UnsupportedDocument`, as they carry no lines. The default `/AFRelationship` is Data, and
  Alternative for XRECHNUNG.
- A pure-PHP PDF parser in `IntrAgile\EInvoicing\Pdf`: classic and stream cross-reference
  sections, object streams, index reconstruction, FlateDecode with predictors, and hard safety
  limits (a breach throws `UnreadablePdf`); no PDF library.
- `intragile/einvoicing-rules-facturx` (Apache-2.0), a suggested package: the Factur-X 1.09.2
  Schematron of the five profiles compiled to rule sets, and the profile XML Schemas.
- Schematron compiler: `report` elements, default flags and synthesized ids for assertions
  without them (`CompileOptions`), and `document()` on files embedded at compile time.
- Factur-X conformance tests: the validator's verdicts equal the official Factur-X 1.09.2 XSLT
  (SaxonC) on 699 documents, PDF/A is checked with veraPDF 1.30.3 (optional `verapdf` group), all
  102 Mustang corpus PDFs parse and all 61 FeRD example invoices are read. Format verified
  offline and, in the release gate, with the official Factur-X Schematron and veraPDF; ZUGFeRD
  PDFs are not sent over Peppol.
- `docs/FACTURX.md` and `docs/PDF.md`.
- EN 16931 code lists as backed enums in `IntrAgile\EInvoicing\CodeList`, generated from the
  CEN validation artefacts 1.3.17.
- The EN 16931-1 semantic model as immutable classes in `IntrAgile\EInvoicing\Model`, with exact
  decimals (`brick/math`).
- `TotalsCalculator`: line net amounts, VAT breakdown, document totals (including prepaid and
  rounding amounts) and a BR-CO check.
- Amount, quantity and rate inputs reject `float` at runtime, in strict and non-strict callers.
- UBL 2.1 and UN/CEFACT CII readers and writers, with safe XML loading that refuses DOCTYPE
  declarations. Writers refuse output the official rules or XML parsers would reject (invalid
  characters, BT-111 without BT-6, more than one buyer or payee identifier), and readers report
  amounts in a currency other than BT-5.
- SaxonC oracle (Docker) running the official CEN validation stylesheets as a test group.
- `docs/MODEL.md`, generated by `bin/generate-model-doc.php` and checked by the test suite.
- `Validator::en16931()`: validation of UBL and CII invoices against the official CEN EN 16931
  rules (validation artefacts 1.3.17) in pure PHP, returning a `ValidationReport` with fatal and
  warning findings and the asserts that could not be evaluated (dynamic errors such as `FORG0001`);
  `validateInvoice()` writes and validates a model invoice.
- An XPath 2.0 engine for the subset the CEN rules use, with Saxon-checked semantics, and a
  Schematron compiler (`bin/compile-schematron.php`, `composer compile-rules`) that turns the
  official preprocessed Schematron into PHP rule files.
- The compiled rules as the EUPL-1.2 package `intragile/einvoicing-rules-en16931`
  (`packages/rules-en16931`).
- A conformance test group that checks the validator's verdicts equal to the official CEN XSLT
  run by SaxonC on a corpus of 1,892 documents (the CEN examples, the CEN unit tests, seeded
  mutations, model invoices and crafted documents); where Saxon aborts with a dynamic error (135
  mutations), only the XPath error code is compared.
- `docs/VALIDATION.md`: how validation works, the supported XPath, what the oracle checks,
  resource use and measured timings.
- `Validator::peppol($rulesDir)`: validation against Peppol BIS Billing 3.0.22, running
  OpenPeppol's copy of the CEN rules (CEN 1.3.16) and then the Peppol rules for UBL and CII. The
  `Validator` constructor accepts a list of rule sets per syntax, and `RuleSet::fromFile()` loads
  custom compiled rule sets.
- `vendor/bin/einvoicing-rules install peppol --dir=DIR [--from=DIR]` downloads the four official
  OpenPeppol Schematron files at the pinned tag 3.0.22 (or reads them from a local folder),
  verifies their SHA-256 checksums and compiles them on the user's machine; `check peppol
  --dir=DIR` tells whether the compiled rules load. No Peppol-derived file is distributed.
  New exceptions `RulesNotInstalled` and `RuleSourceMismatch`.
- XPath engine: `if`, `for`, `some`, ranges, `castable as`, `idiv`, `mod`, the
  `following-sibling` and `preceding-sibling` axes and the string, number and sequence functions
  the Peppol rules use; Schematron `let` variables (lazy) and XSLT 2.0 functions
  (`xsl:function` with `param`, `variable`, `sequence` and `choose`, recursion included); the
  engine limits `INTRAGILE_RANGE` (ranges over 100,000 items), `INTRAGILE_RECURSION` (over
  2,000 nested calls) and `XTDE0640` (circular variable).
- Peppol conformance tests: verdicts checked equal to the OpenPeppol Schematron compiled with the
  ISO Schematron skeleton and run by SaxonC on a corpus of 1,611 documents (CEN examples, Peppol
  examples and unit tests, seeded mutations and model invoices); where Saxon aborts (101
  documents), only the error code is compared. A guard checks that the skeleton-compiled CEN
  1.3.17 Schematron gives the official CEN XSLT's verdicts.
- `docs/PEPPOL.md`: what Peppol validation checks, why the rules are compiled locally, install
  and deployment, verification and timings, and what is not covered yet (SBDH envelope rules,
  Peppol transport).
- Peppol transport contracts in `IntrAgile\EInvoicing\Transport`: `Transport` (send, status),
  `InboundSource` (pending, fetch, acknowledge), `OutboundDocument` (routing metadata read from a
  UBL Invoice or CreditNote, or written from a model invoice), `SendResult`, `DeliveryStatus`,
  `InboundDocument`, `ValidatingTransport` (refuses a document that fails validation before it
  is sent) and `FakeTransport` for tests. Peppol identifiers `ParticipantId`, `DocumentTypeId`
  and `ProcessId`, and the BIS Billing 3.0 identifiers in `PeppolBis3`.
- `HttpClient` over any PSR-18 client and PSR-17 factories (new dependencies `psr/http-client`,
  `psr/http-factory`, `psr/http-message`), with a response size cap and credential redaction.
  Transport exceptions under `Transport\Exception` with `isRetryable()`; a state-changing
  request that got no answer throws `OutcomeUnknown` instead of inviting a duplicate resend.
- Participant lookup: `SmlLocator` (U-NAPTR in the production or test SML), `SmpClient` (SMP 1.x
  ServiceGroup and ServiceMetadata, one redirect, 2 MB cap, parsed with `SafeXml`) and
  `ParticipantLookup`, which reports `Registered`, `NotRegistered` or `Unknown` (never
  `NotRegistered` on a DNS or SMP failure). The resolver is pluggable through `NaptrResolver`.
- `DirectoryClient`: Peppol Directory search and lookup by participant, throttled to the
  Directory's two requests per second per instance.
- `RecommandTransport`: sending, delivery status, inbox polling, fetching (SBDH unwrapped) and
  acknowledging through the Recommand access point API; `RecommandWebhook` verifies the
  HMAC-SHA256 signature of webhook notifications and exposes a deduplication key. Tested offline
  against fixtures written from the published API description, and live on the Peppol test
  network (test group `recommand-live`; Peppol BIS 3 UBL, XRechnung UBL and CII).
- `EnvelopeWriter` and `EnvelopeReader`: the Peppol Business Message Envelope (SBDH), written in
  schema order with the participant ids exactly as in the invoice, and read by namespace.
- `Validator::peppolEnvelope($dir)`: the official Peppol envelope rules (`BR-SBDH-1` to
  `BR-SBDH-4`) on a whole Standard Business Document, compiled from
  `PeppolBIS-Envelope-Rules.sch`, with verdicts checked equal to SaxonC on 24 envelopes.
- `docs/TRANSPORT.md`: sending, HTTP client setup, errors, lookup, Directory, receiving and
  webhooks, the SBDH envelope, what is verified and the known limitations.
- XRechnung 3.0.2 validation: `XRechnungValidator` reproduces the KoSIT validator 1.6.3 with the
  XRechnung validator configuration 2026-08-31. The first scenario whose match holds is applied
  (XRechnung CIUS, Extension and CVD, plain EN 16931; UBL Invoice, UBL CreditNote and CII), the
  document is checked against the scenario's XML Schema and, only when schema valid, against CEN
  1.3.16 and XRechnung 2.6.0; the scenario's custom levels then replace rule flags. A
  specification identifier that matches no scenario throws `UnsupportedDocument` listing the
  accepted ones. `ValidationReport` gains `schemaErrors` and `scenario`.
- `XRechnung::processControl()` and the identifiers `XRechnung::CIUS`, `EXTENSION`, `CVD` and
  `PEPPOL_PROFILE` for writing XRechnung from the model.
- The compiled XRechnung rule sets, the scenario table (generated from KoSIT's `scenarios.xml`)
  and KoSIT's copies of the UBL 2.1 and CII D16B schemas as the Apache-2.0 package
  `intragile/einvoicing-rules-xrechnung` (`packages/rules-xrechnung`, with `NOTICE` and
  `SOURCE.md`). It is a `suggest` of the core; `XRechnungValidator::create()` throws
  `RulesNotInstalled` naming the package when it is missing. `composer compile-rules -- --check`
  covers both rule packages.
- A compiled CEN 1.3.16 build beside 1.3.17 in `intragile/einvoicing-rules-en16931`
  (`RuleFiles::ubl('1.3.16')`, `RuleFiles::cii('1.3.16')`, `RuleFiles::VERSIONS`), the release
  KoSIT pins.
- `SchemaValidator`: XML Schema validation against a pinned XSD only, offline (a non-local import
  or include is refused), returning `SchemaError`s in document order; an unusable schema throws
  `UnusableSchema`, never a finding.
- Schematron engine: `include` (confined to an include root, `Compiler::compile()` takes it as an
  optional argument), pattern `let`s as global variables visible to `xsl:function`s (a let that
  refers to a later one is a compile error), `name` and `value-of` in assert messages, and union
  rule contexts such as `(A | B)/C`.
- A KoSIT oracle (`docker/kosit/run.sh`, test group `kosit-oracle`): the KoSIT validator 1.6.3
  daemon in Docker; probe tests pin its behaviour, and the conformance test checks the scenario,
  XML Schema validity, verdict and acceptance equal to KoSIT on 584 documents (the KoSIT test
  suite, the XRechnung Schematron unit tests, the configuration tests, the CEN 1.3.16 examples,
  mutations, dynamic-error and refused files).
- `composer fetch-official` also downloads the pinned KoSIT releases (Schematron, validator
  configuration, test suite) and the CEN 1.3.16 release, verifies their SHA-256 checksums and
  checks every unpacked KoSIT file against a manifest. The KoSIT jar is never downloaded.

### Changed

- **Transport (security):** e-invoice.be refuses a signed download URL whose host is an IP literal,
  `localhost`, a name under `.localhost`, or a shorthand or numeric IPv4 form (`127.1`,
  `2130706433`, `0x7f.1`), and an e-invoice.be 404 on upload names the base URL and API version.
- **Transport:** e-invoice.be webhooks refuse a `data.document_id` that is not of the form
  `doc-<letters and digits>`; webhook account ids and deduplication keys of B2Brouter,
  e-invoice.be and Recommand are trimmed; a B2Brouter state-change webhook whose state is not a
  string gives a null delivery state.
- **PDF:** the stream cap is 40 MiB (previously 64 MiB), so an index plus one decoded stream fit
  PHP's default 128M `memory_limit`; `FacturXPdfReader` reports object streams skipped during an
  index reconstruction as a warning.
- **Participant lookup:** the SMP document type scheme and the `busdox-docid-qns::` prefix are
  compared case-insensitively.
- **Peppol transport (public API):** `Recommand\WebhookEvent` is removed in favour of
  `Transport\Webhook\WebhookEvent`, which `RecommandWebhook::parse()` now returns. Its fields:
  `kind` (a `WebhookKind`) is new; `deduplicationKey` (always set) replaces `idempotencyKey`;
  `accountId` replaces `companyId`; `type`, `documentId`, `deliveryState` and `failure` are kept.
- **Peppol transport (public API):** `RecommandWebhook::verify(string $rawBody, array $headers)`
  takes the request headers instead of the signature header value.
- **Recommand (behaviour change):** without an `X-Idempotency-Key` header, the webhook
  deduplication key is `"{type}:{documentId}:{state}"` (the delivery state value, empty without
  one) instead of `null`. A signature header that appears more than once, even with identical
  values, is refused with `AuthenticationFailed`. An event type other than `document.received`,
  `document.sent` and `document.delivery_status_changed` is `WebhookKind::Other`.
- **Peppol transport (behaviour change):** a UBL document sent over Peppol needs the exact Peppol
  BIS specification identifier (BT-24) or an XRechnung pair of root element and BT-24. The
  writers' default `urn:cen.eu:en16931:2017` (an invoice without process control) is refused with
  guidance to set `new ProcessControl(PeppolBis3::CUSTOMIZATION, PeppolBis3::PROCESS)`. An
  XRechnung document must use the Peppol billing process (BT-23).
- **Peppol transport (public API):** `ValidatingTransport::__construct()` takes a
  `DocumentValidator` instead of a `Validator`; the type is wider, so existing callers keep
  working.
- **Transport (behaviour change):** Peppol Directory answers 500, 502, 503 and 504 throw the
  retryable `TransportUnavailable` instead of `UnexpectedResponse`. `FakeTransport::fetch()` and
  `acknowledge()` of an unknown id throw `UnexpectedResponse` instead of
  `InvalidArgumentException`; a queued `SendResult` with an empty id gets `fake-q-1`, `fake-q-2`,
  …, and a generated id never repeats one already returned.
- **Recommand (behaviour change):** `RecommandConfig` refuses an API key id or secret shorter than
  eight characters, without quoting it, and trims the company id. An inbox `createdAt` that is not
  an ISO 8601 time with a time zone is an `UnexpectedResponse`. A webhook status event whose
  `deliveryStatus` is `null` gives `DeliveryState::Unknown`. A whitespace-only document id throws
  `InvalidArgumentException`.
- **Participant lookup:** the SMP answer cap is 2 MiB (2,097,152 bytes, previously 2,000,000) and
  applies while the answer is read; an endpoint answer whose `DocumentIdentifier` does not repeat
  the requested document type exactly gives `Unknown`.
- **SBDH:** `EnvelopeReader` refuses an envelope whose header is not the first element or appears
  more than once, a `COUNTRY_C1` that is not two upper-case letters, a `CreationDateAndTime` that
  does not exist, and a `Standard` or `Type` that does not name the payload root.
- **Schematron compiler:** a file reached through more than one include is inlined only once, and
  a repeated inclusion of a file that declares global lets is refused (Saxon's XTSE0630). Include
  paths are compared with `/` as the separator, so Windows paths work. A compiled rule file whose
  embedded documents do not match their recorded SHA-256 is refused when it is loaded.
- **XRechnung validation:** the scenario table compiler refuses attributes and repeated elements
  the KoSIT configuration does not use; `XRechnungValidator` refuses a rule file of another
  version than the scenario names (`RulesNotInstalled`, naming both).
- **XML Schema loading:** a `file://` URI with a host other than `localhost` (a remote share) is
  refused like a network URI, with `UnusableSchema`; that includes `file://C:/x`, whose
  well-formed form is `file:///C:/x`.
- **Factur-X:** a PDF 2.0 input is embedded into with a warning, or refused with `NotPdfA` in
  strict mode; `FacturXXmlWriter` checks the reduced XML against the profile schema once more and
  throws `LogicException` on a failure; a profile schema import with an absolute or escaping
  `schemaLocation` is refused with `UnusableSchema`.
- **PDF:** a name-tree key that is not a string makes the PDF unreadable; an indirect `/Filter` on
  a cross-reference stream leads to index reconstruction; one unreadable object stream is skipped
  and counted instead of aborting the reconstruction; after a reconstruction, `size()` is the
  highest object number plus one.
- **Rule installer:** backups are hard links and each file is replaced by an atomic rename;
  `PartialInstall` names the failed files and every backup left behind.
- **Packaging:** the eight packages (five engine packages and three entry packages) share one
  version. The core requires
  `intragile/einvoicing-rules-en16931` `^1.0` and `psr/http-client` `^1.0.1`, and conflicts with
  the optional rule packages outside `^1.0`; each rule package conflicts with cores outside
  `^1.0`; `brick/math` is allowed in `^0.14.8 || ^1.0`, since fresh Laravel 13 applications lock
  version 1. The `rules-facturx` `LICENSE` is the plain Apache-2.0 text, with Mustang's external
  components note moved to `NOTICE`. The calculation code uses the camel-case `RoundingMode` cases
  (`Rounding::MODE` is `RoundingMode::HalfUp`).
- **Validation:** `Validator::validateInvoice()` on the envelope validator throws
  `LogicException`, since an envelope validator cannot validate an invoice.
- Compiled rule files are written in format 4, which adds `report` entries and the embedded
  `documents` of `document()` to format 3. Formats 2, 3 and 4 are all read, so rule files compiled
  earlier need no recompile.
- The package requires `ext-zlib`, for the PDF streams.
- `UnsupportedDocument` is no longer `final`: `ProfileMismatch`, `NotPdfA`, `UnreadablePdf` and
  other Factur-X and PDF refusals extend it, so one `catch` covers them.
- `einvoicing-rules install peppol` downloads and compiles five official files instead of four,
  adding the envelope rules (`peppol-envelope-3.0.22.php`). `check` exits 1 on a folder written
  by an earlier version until `install` is run again; `Validator::peppol()` keeps working with it.
- `install` restores the previously installed rules when moving the new files into place fails;
  `PartialInstall` is thrown only when that restore fails as well.
- The rule `Downloader` opens HTTPS streams through an injectable `StreamOpener` (default
  `PhpStreamOpener`), so its redirect, size and time limits are tested offline.
- The validation result types are `IntrAgile\EInvoicing\Validation\{Finding, DynamicError,
  Severity}` (moved from `Schematron`). `ValidationReport` renames `errors` to `dynamicErrors`,
  adds `information()`, and replaces `ruleSet` and `version` with `ruleSets`, the list of rule
  sets that ran as `"<id> <version>"`. The classes under `IntrAgile\EInvoicing\Schematron` and
  `IntrAgile\EInvoicing\XPath` are marked `@internal`, apart from their exceptions and
  `RuleSet`, which is public.
- Compiled rule files carry a `format` key and are written in format 3, which adds the optional
  message parts of an assert (`name`, `value-of`) to format 2. Formats 2 and 3 are both read, so
  Peppol rules installed by an earlier version need no reinstall; a rule file of any other format
  is refused with `UnsupportedSchematron` asking to recompile it. `CompiledRuleSetWriter` takes
  the origin named in the file header.
- The Schematron compiler refuses attributes outside those the CEN and Peppol schemas use (for
  example `pattern/@documents` or `assert/@diagnostics`) and processing instructions inside an
  assert, instead of ignoring them.
- Requires `brick/math` ^0.14.8 (previously ^0.12 or ^0.13): the first release with every
  method the core uses, and within the range Laravel 13 installs.

### Fixed

- **PDF:** a PHP deprecation raised while a PDF or Factur-X file is read no longer turns into
  `UnreadablePdf`; it goes to PHP's own error handling. Warnings and notices still do, even when
  masked or suppressed.
- **Transport:** `HttpClient` redacts a response body before it cuts the 500-byte excerpt, so a
  secret across the cut is replaced whole.
- **Peppol identifiers:** a participant identifier that is not valid UTF-8 is refused with a clear
  message.
- **PDF:** decode errors no longer keep the decoded buffers alive through their exception traces.
- **XML Schema loading:** `SchemaValidator` no longer turns unrelated PHP warnings raised during
  validation into `UnusableSchema`.
- **Factur-X:** the Factur-X XMP extension schema is written once, whatever form the existing
  packet uses, and an `rdf:RDF` nested inside a property is no longer read as the PDF/A
  declaration; comments in elements the reduction empties are removed.
- **Schematron:** compiled rule files with integer-like `document()` URIs load, and an empty list
  of message parts is refused.
- The UBL writer refuses a purchase order reference (BT-13) of exactly `NA` beside a sales
  order reference (BT-14): `NA` is the placeholder it writes when only BT-14 exists, so the
  value would be read back as absent.
- The UBL reader recognises the card network placeholder `NA` with surrounding whitespace.
- A reported amount currency names the business term of the amount (for example BT-146) and,
  for BT-111, the VAT accounting currency (BT-6) instead of always BT-5.
- Both writers check every text of the model before writing and refuse invalid UTF-8 or
  characters outside XML 1.0 with the model path and the business term (for example
  `notes[0].text (BT-22)`), instead of only the element name.
- The UBL writer writes the payment means text (BT-82) only on the first `cac:PaymentMeans`,
  not again on the one of each further credit transfer, which broke UBL-SR-46.

---

Developed and maintained by [IntrAgile Kft.](https://intragile.eu)
