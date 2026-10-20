# Spec: PayU SubmitRequest Refactor

**Date**: 2026-10-14
**Status**: **CLOSED / SUPERSEDED** by [`2026-10-20-payu-order-create-completion.md`](2026-10-20-payu-order-create-completion.md)
**Author**: Grilling session outcome
**Last updated**: 2026-10-20 - spec zamknięty i przekazany do `2026-10-20-payu-order-create-completion.md`; robota z 19.10 (13 VO w `ValueObject/ThreeDs/`) udokumentowana w progress log

---

> **⚠️ SPEC ZAMKNIĘTY (2026-10-20).**
> Realizacja zatrzymała się na Stage 3. Kod zawiera dodatkowo pracę z **19.10** nie opisaną tutaj
> (13 VO w `Domain/ValueObject/ThreeDs/`), a część decyzji została zmieniona — m.in. model extension
> bez `key()` (D1), `customerIp` w `CustomerReference` dostarczany commandem (D3) i konwencja
> numeryczna „wszystko jako string" (D2).
> **Kontynuacja:** [`2026-10-20-payu-order-create-completion.md`](2026-10-20-payu-order-create-completion.md).
> Ten dokument pozostaje jako zapis historyczny (Stages 1–3).

---

## Context

OrderCreateRequest is the PayU-specific implementation of CoreSubmitRequest (marker interface). It serializes to PayU OrderCreateRequest JSON. Current issues:

- 8 optional fields without validation (`settings`, `mcpData`, `threeDsAuthentication`, `riskData`, `credit`, `submerchant`, `deviceFingerprint`, `donation`)
- No extension mechanism for future PayU fields
- products + shoppingCarts both allowed (PayU decides)
- Mutable final class (required for BeforeSubmit event mutation)

> Verification notes (2026-10-16): this spec was verified against the authoritative PayU OpenAPI v2.1 (`payu-api-ref.yaml`) and the actual codebase (`OrderCreateRequest`, `PayUGateway`, existing Settings VO, Core interfaces). Discrepancies and decisions are described in the sections below and in the progress log.

---

## Decisions

### 1. Class Mutability

Keep: final class with public properties (not readonly).
Reason: BeforeSubmit event allows clients to mutate the request before submission (BeforeSubmit is readonly but holds a reference to the mutable request). readonly + clone-with would work but requires changing all existing/future listeners.

### 2. Minimal Core + Extensions

OrderCreateRequest keeps ONLY:

- fields required by the PayU v2.1 OrderCreateRequest schema (verified in KB payu-api-ref.yaml): customerIp, merchantPosId, description, currencyCode, totalAmount, products
- a small set of practically essential fields: extOrderId, buyer, notifyUrl, continueUrl

Everything else lands in sensibly grouped extensions implementing OrderCreateRequestExtension.

Core fields:

| Field | Type | Why |
|-------|------|-----|
| customerIp | string | required by PayU |
| merchantPosId | string | required by PayU |
| description | string | required by PayU |
| currencyCode | string | required by PayU |
| totalAmount | int | required by PayU |
| products | list<Product> | required by PayU |
| extOrderId | ?string | idempotency on PayU side; gateway always sets from paymentId |
| buyer | ?Buyer | practically every payment needs buyer email |
| notifyUrl | ?string | gateway sets from Configuration; without it no webhooks |
| continueUrl | ?string | redirect flow return URL; gateway sets from Configuration |

Extensions (all remaining optional PayU fields):

| Extension | PayU fields | Group rationale |
|-----------|-------------|-----------------|
| DescriptionsExtension | additionalDescription, visibleDescription, statementDescription | descriptions on statements/UI |
| PaymentTermsExtension | validityTime, cardOnFile, recurring | payment terms |
| ThreeDsExtension | threeDsAuthentication, riskData, deviceFingerprint | whole 3DS/antifraud block |
| MarketplaceExtension | submerchant, mcpData | marketplace / multi-currency |
| CreditExtension | credit | installments/credit |
| DonationExtension | donation | charity donations |
| Settings (VO implements the interface directly, key 'settings') | settings | existing VO with validation, no wrapper class |
| PayMethodsExtension | payMethods | restrict available payment methods |
| ShoppingCartsExtension | shoppingCarts | alternative to products |

Rule: VOs are created ONLY for complex structures (objects with many fields / nesting). Simple types are NOT wrapped in objects - in the context of a plain partner request this is unnecessary abstraction.

### 3. Extension Points (`OrderCreateRequestExtension`)

Interface in src/PayWire/Gateway/PayU/src/Domain/OrderCreateRequestExtension.php:

```php
interface OrderCreateRequestExtension extends \JsonSerializable {
    public function key(): string;           // e.g. 'three_ds'
}
```

SubmitRequest changes:

```php
/** @var array<string, OrderCreateRequestExtension> */
public array $extensions = [];

public function with(OrderCreateRequestExtension ...$extensions): void {
    foreach ($extensions as $extension) {
        $this->extensions[$extension->key()] = $extension;
    }
}
```

Client usage:

```php
$request->with(new ThreeDsExtension(...), new MarketplaceExtension(...));
$request->with(...$extensions);   // spread of an array
```

jsonSerialize(): base fields first, then merge fragments returned by each extension (each extension serializes only its own keys). Duplicate key overrides the previous extension.

Note: the class is mutable (decision #1), so with() mutates in place and returns void.

### 4. products vs shoppingCarts

No XOR enforcement. products stays in core (required by PayU); shoppingCarts moves to ShoppingCartsExtension. Both serialized when present. PayU validates.

### 5. extOrderId

Use payment->paymentId (UUID v7) - already available, no generator needed.

### 6. Recurring Fields

Do not add recurringCycle/recurringPeriod - not present in PayU v2.1 OrderCreateRequest.

### 7. customerIp Resolution

Service interface in Core: CustomerIpResolver with resolve(): string.

Implementation location: the resolver is injected into the PayUGateway constructor - NOT into SubmitPaymentHandler (the handler does not create the request; the gateway does).

Symfony Bridge implementation at src/PayWire/Bridge/Symfony/src/Infrastructure/Http/SymfonyCustomerIpResolver.php uses RequestStack and Request::getClientIps() with trusted_proxies/trusted_headers from framework.yaml.

Requires symfony/http-foundation in Bridge/Symfony require (done in Stage 0).

Fallback: when no resolver is injected, the gateway keeps an explicitly provided value instead of a hardcoded placeholder.

BeforeSubmit event still allows override after resolution.

### 8. DeviceFingerprint Validation

API v2.1: deviceFingerprint is a string (maxLength 255), not an object.
Validation inside ThreeDsExtension constructor: null or string of length 1..255.
The deviceId/deviceType/ipAddress/userAgent structure from the original spec does not exist in API v2.1 OrderCreateRequest.

### 9. Enums for known values

Enums are created for values known from API v2.1; serialization reads ->value.

| Enum | Values |
|------|--------|
| PayMethodType | PBL, CARD_TOKEN, PAYMENT_WALL, BLIK_AUTHORIZATION_CODE, BLIK_TOKEN, TRANSPARENT |
| AuthorizationType | PRE_AUTHORIZATION, AUTHORIZATION |
| SourcePaymentFlow | APPLE_PAY, CARDS, MDES, GOOGLE_PAY, VISA_MOBILE, VTS |
| ChallengeRequested | YES, NO, MANDATE |
| ExemptionValue | LOW_RISK, LOW_VALUE |
| RejectionHandling | PERFORM_AUTHENTICATION, DECLINE |

Location: src/PayWire/Gateway/PayU/src/Domain/Enum/.

Note: OrderType/ShipIndicator enums were created then removed - their only call site is merchantRiskIndicator (nested in threeDsAuthentication), which is out of scope for now (YAGNI). Create them together with the merchantRiskIndicator VO when a real use case appears.

Note: exemption in threeDsAuthentication is an object {value (ExemptionValue), rejectionHandling (RejectionHandling, required), riskScore} - it needs an Exemption VO in Stage 3, not a bare enum.

---

## Files to Create/Modify

### New Files

1. src/PayWire/Gateway/PayU/src/Domain/OrderCreateRequestExtension.php
2. src/PayWire/Gateway/PayU/src/Domain/ValueObject/Settings.php (moved from Domain/, implements OrderCreateRequestExtension)
3. src/PayWire/Gateway/PayU/src/Domain/ValueObject/Browser.php
4. src/PayWire/Gateway/PayU/src/Domain/ValueObject/ThreeDsAuthentication.php
5. src/PayWire/Gateway/PayU/src/Domain/ValueObject/RiskData.php
6. src/PayWire/Gateway/PayU/src/Domain/ValueObject/Credit.php
7. Extensions in src/PayWire/Gateway/PayU/src/Domain/Extension/: DescriptionsExtension, PaymentTermsExtension, ThreeDsExtension, MarketplaceExtension, CreditExtension, DonationExtension, PayMethodsExtension, ShoppingCartsExtension
8. Enums in src/PayWire/Gateway/PayU/src/Domain/Enum/
9. src/PayWire/Core/src/Domain/Shared/CustomerIpResolver.php
10. src/PayWire/Bridge/Symfony/src/Infrastructure/Http/SymfonyCustomerIpResolver.php

### Modified Files

1. src/PayWire/Gateway/PayU/src/Domain/OrderCreateRequest.php
   - Minimal core constructor (10 fields from decision #2)
   - extensions array + with() (in-place mutation)
   - jsonSerialize(): base fields + merged extension fragments
2. src/PayWire/Gateway/PayU/src/PayUGateway.php
   - Constructor: optional ?CustomerIpResolver
   - prepareSubmitRequest(): minimal core construction; remove hardcoded '127.0.0.1'
3. src/PayWire/Bridge/Symfony/composer.json - done in Stage 0

---

## Implementation Plan (checkpoints)

Each stage ends with an entry in the progress log and requires acceptance before moving on.

- [x] Stage 0 - Update this spec + add http-foundation dependency to Bridge
- [x] Stage 1 - OrderCreateRequestExtension interface; move/adjust Settings VO (implements interface)
- [x] Stage 2 - Enums (PayMethodType and others) + integration with PayMethod
- [x] Stage 3 - 3DS VOs: Browser, ThreeDsAuthentication, RiskData + ThreeDsExtension
- [ ] ~~Stage 4~~ - **moved to successor spec** (S3) - scope changed: Descriptions, MCPData, PayMethods, ShoppingCarts, Credit, Donation, Submerchant
- [ ] ~~Stage 5~~ - **moved to successor spec** (S4) - scope changed: numeric fields now serialize as strings (D2)
- [ ] ~~Stage 6~~ - **moved to successor spec** (S5) - **redesigned**: IP captured at `Payment` creation, not in the gateway (D3)
- [ ] ~~Stage 7~~ - **moved to successor spec** (S6/S7) - `submit()` implementation + phparkitect rules

> Stages 4-7 were never started in this spec. Their (revised) scope lives in
> [`2026-10-20-payu-order-create-completion.md`](2026-10-20-payu-order-create-completion.md).

---

### 10. Sandbox Verification of payMethod Required Fields

Verified empirically against the PayU sandbox (`https://secure.snd.payu.com`, public test POS `300746`) on 2026-10-16. The OpenAPI schema in `payu-api-ref.yaml` is **over-restrictive** for these fields:

| Field | OpenAPI (`payu-api-ref.yaml`) | Sandbox reality |
|-------|-------------------------------|-----------------|
| `payMethod.type` | required | **optional** - order created without it |
| `payMethod.value` | required | **optional** - order created without it |
| `threeDsData.status3Ds` | required | **optional** - `tavv` alone accepted |
| `threeDsData.dsTransactionId` | required | **optional** - `tavv` alone accepted |

Behavioural findings:

- **`type` is not cosmetic**: `type=PAYMENT_WALL` switches PayU into the wallet flow (`statusCode: SUCCESS`, straight to the payment page, no 3DS challenge). The identical payload without `type` returns `WARNING_CONTINUE_3DS`. Reproduced twice.
- **Unknown enum values are silently ignored**: `type=BOGUS_NOT_A_TYPE` created an order with no validation error.
- **Explicit JSON nulls are tolerated**: both `"value": null` and `"type": null` created orders.
- The schema description of `value` ("Payment type for PBL, CARD_TOKEN") matches reality - it is only meaningful for those two types.

Consequence for PayMethod:

- The domain may require `type` (it drives PayU behaviour) while keeping `value` optional.
- The documented digitalWallet request (no `type`, no `value`) stays reproducible.
- This decision supersedes the Stage 2b note "value is now required (non-nullable)".

---

## Progress Log

### 2026-10-16 - Stage 0

- Spec updated with corrections after verification against API v2.1 and codebase
- Decisions recorded: P1 (VOs in ValueObject/), P2 (resolver in PayUGateway constructor), P3 (enums + serialization via ->value)
- Rule recorded: no VOs for simple types
- Added symfony/http-foundation to Bridge/Symfony require (v8.1.9 installed)

### 2026-10-16 - Design round 2 (pre-Stage 1)

- OrderCreateRequest becomes minimal: only PayU-required fields + extOrderId, buyer, notifyUrl, continueUrl
- All other optional fields move to sensibly grouped extensions
- Interface renamed: PayUExtension -> OrderCreateRequestExtension
- Client API: $request->with(...$extensions) - in-place mutation returning void; duplicates override by key()
- continueUrl stays in core per user decision; Option A accepted for the rest

### 2026-10-16 - Stage 1

- Created Domain/OrderCreateRequestExtension.php (key() + JsonSerializable)
- Moved Settings VO to Domain/ValueObject/Settings.php; implements OrderCreateRequestExtension (key 'settings')
- Deleted old Domain/Settings.php - it was dead code (OrderCreateRequest::$settings is a plain ?array, PayUGateway passes null, zero references)
- Added tests/ValueObject/SettingsTest.php (7 tests)
- Verified: phpunit OK (7 tests), phpstan OK, cs-fixer clean, phparkitect OK
- No changes to existing files were needed
- Correction: replaced deprecated expectExceptionMessage() with expectExceptionMessageIs() in SettingsTest; rule added to root AGENTS.md (Never section)

### 2026-10-16 - Stage 2

- Created 8 enums in Domain/Enum/: PayMethodType, AuthorizationType, SourcePaymentFlow, ChallengeRequested, ExemptionValue, RejectionHandling, OrderType, ShipIndicator (values verified against payu-api-ref.yaml in KB)
- PayMethod: type/authorizationType/sourcePaymentFlow now typed as enums; jsonSerialize serializes via ->value; removed Assert::notEmpty (enum guarantees non-empty) and unused import
- Added tests/Domain/PayMethodTest.php (2 tests)
- Correction: removed tests/Enum/*Test.php (8 files) - asserting enum ->value against its own literal is a tautology, not a behavior test; rule added to root AGENTS.md (Core Principles)
- Correction: removed OrderType/ShipIndicator enums - no call site until merchantRiskIndicator is handled (YAGNI); 6 enums remain
- Verified after corrections: phpunit OK (9 tests), phpstan OK, cs-fixer clean
- Verified: phpunit OK, phpstan OK, cs-fixer clean, phparkitect OK
- No external call sites of PayMethod existed - no other files needed changes

### 2026-10-16 - Stage 2b (PayMethod payload VOs)

- PayMethod refactored: core fields stay on the class (type, value, authorizationCode, authorizationType, amount); all complex/optional payloads became typed readonly VOs in Domain/ValueObject/
- value is now required (non-nullable) - verified as required in payu-api-ref.yaml
- specificData changed from ?list<array> to list<SpecificData> (empty list omitted from payload)
- New VOs: Card, CardInstallments, SpecificData, ThreeDsData, BlikData, BlikRecurring, ClickToPay (interface + key()), ClickToPayVisa, ClickToPayMastercard
- New enums: ThreeDsStatus, RecommendedAuthLevel, BlikCountryCode
- Named constructors exist ONLY where PayU requires a fixed field combination:
  - clickToPayVisa() / clickToPayMastercard() auto-set type=PBL + value=c (verified in KB) and wrap the oneOf branch under its brand key
  - digitalWallet() groups card + threeDsData + sourcePaymentFlow; type/value remain explicit params because the correct values for wallet flows are unverified in KB
- Plain combinations (e.g. type=PBL + value=blik) use the constructor directly - no named constructor needed
- No with() on readonly VOs: they are shared across requests, so mutation would leak between them; named constructors encapsulate valid combinations instead
- Verified: phpunit OK (58 tests), phpstan OK, cs-fixer clean, phparkitect OK

### 2026-10-16 - Sandbox verification of payMethod required fields

- Verified empirically against PayU sandbox (public test POS `300746`) that OpenAPI over-declares required fields
- `payMethod.type` and `payMethod.value` are both OPTIONAL - orders created without them (HTTP 302 + orderId)
- `threeDsData.status3Ds` and `dsTransactionId` are OPTIONAL - `tavv` alone passed validation
- `type=PAYMENT_WALL` changes behaviour: SUCCESS + payment page (no 3DS) vs WARNING_CONTINUE_3DS without it; reproduced twice
- Unknown type values are silently ignored (`BOGUS_NOT_A_TYPE` created an order)
- Explicit JSON nulls for type/value are tolerated
- Recorded as decision #10; supersedes the Stage 2b note "value is now required (non-nullable)"

### 2026-10-16 - Stage 2c (PayMethod named constructors + relaxed required fields)

- PayMethod: constructor is now private; all creation goes through named constructors
- `PayMethod::of(PayMethodType $type, ?string $value = null, ...)` is the general escape hatch for flows without a fixed field combination (BLIK, CARD_TOKEN, plain card). It deliberately omits the fields owned by named constructors (`clickToPay`, `card`, `threeDsData`, `sourcePaymentFlow`) so every field stays reachable through exactly one entry point
- `value` is now nullable with a `null` default in the constructor - sandbox proved PayU does not require it; `Assert::nullOrStringNotEmpty()` still rejects empty strings
- `digitalWallet()` no longer takes type/value: it hardcodes `type=PAYMENT_WALL` (sandbox-verified to switch PayU into the wallet flow) and omits value
- `clickToPayVisa()` / `clickToPayMastercard()` / `digitalWallet()` all build via `new self(...)` directly rather than delegating to `of()`
- ThreeDsData: `status3Ds` and `dsTransactionId` are now nullable - sandbox accepted `tavv` alone. No "at least one field" invariant was added: PayU's schema declares no required fields here, and inventing one would repeat the over-restriction mistake
- Tests: PayMethodTest rewritten to use `of()`; added `testJsonSerializeOmitsValueWhenNotProvided` and `testDigitalWalletReproducesDocumentedPayURequest` (encodes the exact sandbox-verified payload); ThreeDsDataTest gained `testJsonSerializeWithTavvOnly`
- Verified: phpunit OK (61 tests, 103 assertions), phpstan OK, cs-fixer clean, phparkitect OK

### 2026-10-16 - Stage 2d (BLIK named constructors + wallet authorizationCode research)

- Added three BLIK named constructors; `blikData` removed from `of()` so every field stays reachable through exactly one entry point:
  - `blikRedirect()` -> `type=PBL`, `value=blik`
  - `blikAuthorizationCode(string $code, ?BlikData $blikData = null)` -> `type=BLIK_AUTHORIZATION_CODE`, code goes into `value`
  - `blikToken(string $token, ?BlikData $blikData = null)` -> `type=BLIK_TOKEN`, token goes into `value`
- Three constructors are the minimum, not laziness: all three BLIK flows carry a **different `type`**, and a named constructor's job is to bind `type` to the meaning of `value`. A single constructor would have to accept `type` as a parameter, degenerating into `of()` with a `match` and zero added safety (worse than `of()`, since it invites `PBL` with a code in `value`)
- KB `payu-api-ref.yaml` L6665-6667 confirms ownership: `blikData` is described as "Additional data for BLIK payment with T6 or token" - i.e. the two transparent flows only, never the PBL redirect
- `authorizationCode` **stays in `of()`** as an unvalidated escape hatch. Research finding: [Google Pay docs](https://developers.payu.com/europe/docs/payment-solutions/cards/digital-wallets/google-pay/) require it verbatim - `{"value":"ap","type":"PBL","authorizationCode":"<base64 Google Pay token>"}`. So the earlier claim that `authorizationCode` is BLIK-only was wrong; it is a generic "external credential" field
- Two distinct payload patterns now documented: wallets put a **selector** in `value` (`ap`) and the credential in `authorizationCode`; BLIK transparent puts the **credential** in `value`
- No mutual-exclusion invariant (`value` + `authorizationCode`) was added - per decision #10, unverified in sandbox. Note the invariant would have to be BLIK-scoped anyway, since Google Pay legitimately sends both fields
- Apple Pay payload **unverified**: the "Creating an Apple Pay Order" section is unreachable (page truncates mid-content on fetch; tried EN, PL and anchor URLs). Wallet named constructors deliberately deferred until sandbox verification - the required `value` selector (`ap`) is ambiguous and must not be hardcoded on speculation
- Tests: PayMethodTest gained 4 BLIK tests; `testJsonSerializeSerializesNestedValueObjects` no longer passes `blikData` through `of()`
- Verified: phpunit OK (65 tests, 107 assertions), phpstan OK, cs-fixer clean, phparkitect OK

### 2026-10-16 - Stage 3 (3DS VOs + ThreeDsExtension)

- Created `Domain/ValueObject/Browser.php` - all 9 fields of the KB `browser` schema are **required**; `javaEnabled` is boolean, the rest are strings. The schema declares `screenWidth`/`screenHeight`/`timezoneOffset`/`colorDepth` as `type: string`, so they are kept as strings instead of inventing int coercion. `language` maxLength 8
- Created `Domain/ValueObject/Exemption.php` - `value` (ExemptionValue) + `rejectionHandling` (RejectionHandling) required, `riskScore` maxLength 128. Per the spec note above, exemption is an object, not a bare enum
- Created `Domain/ValueObject/ThreeDsAuthentication.php` - holds `challengeRequested`, `exemption`, `browser`. All optional: the KB `threeDsAuthentication` schema declares **no** required fields
- Created `Domain/ValueObject/RiskData.php` - thin wrapper over `Browser`, which is required in the KB `riskData` schema
- Created `Domain/Extension/ThreeDsExtension.php` - groups `threeDsAuthentication` + `riskData` + `deviceFingerprint`, `key()` = `three_ds`. First class in the new `Domain/Extension/` namespace
- `deviceFingerprint` validated as string maxLength 255 per decision #8; KB confirms it is a string, not an object
- **No `exemption` XOR `challengeRequested` invariant.** The KB describes exemption as "Exclusive with challengeRequested", but there is no evidence PayU enforces it. Consistent with decision #10: prefer passing the payload through over over-restricting on an unverified rule
- **Deferred - documented gap:** `sdk`, `recurring`, `cardholder` and `merchantRiskIndicator` are nested objects of `threeDsAuthentication` that are not modelled yet. Precedent: the spec already defers `merchantRiskIndicator` (YAGNI). Unlike `PayMethod`, which keeps `of()` as an escape hatch, these fields are currently **unreachable** through the VO - flagged for a user decision before Stage 4
- Tests: 16 new (BrowserTest 4, ExemptionTest 3, ThreeDsAuthenticationTest 3, RiskDataTest 1, ThreeDsExtensionTest 5)
- Verified: phpunit OK (81 tests, 124 assertions), phpstan OK, cs-fixer clean, phparkitect OK

### 2026-10-19 - undocumented work (recorded retroactively on 2026-10-20)

- The "documented gap" from Stage 3 was closed: `sdk`, `recurring`, `cardholder`,
  `merchantRiskIndicator` were modelled as VOs
- All 3DS VOs moved to a new sub-namespace `Domain/ValueObject/ThreeDs/` (13 classes) - **not
  reflected in this spec's "Files to Create" section**
- New tests added: `SdkTest`, `MerchantRiskIndicatorTest`, `CardholderTest`, `RecurringTest`,
  `AccountInformationTest`, `BillingAddressTest`, `MerchantFundsTest`, `SdkEphemPubKeyTest`
- `Browser`/`Sdk` numeric fields (`screenWidth`, `screenHeight`, `timezoneOffset`, `colorDepth`,
  `sdkMaxTimeout`) were changed from `string` to `int` with a cast in `jsonSerialize()` - the
  OpenAPI declares them as `type: string`, but PayU examples send them as strings too; the int
  domain type with a serialization cast was chosen
- **Not verified in sandbox** - see D2 in the successor spec

### 2026-10-20 - spec closed

- Realization stopped at Stage 3; Stage 4-7 never started
- `PayUGateway::submit()` is still a stub; `prepareSubmitRequest()` hardcodes `customerIp: '127.0.0.1'`
- Decisions reversed / refined in the successor spec:
  - **D1** - `key()` removed from `OrderCreateRequestExtension`; extensions merge via
    `jsonSerialize()` fragments instead of a synthetic grouping key (`three_ds` is not a PayU key)
  - **D2** - all numeric wire fields serialize as strings (KB `payu-api-ref.yaml:1071-1078`:
    `totalAmount` has `type: string`, `example: '3200'`); `OrderCreateRequest::$totalAmount` and
    `$validityTime` must be cast
  - **D3** - `customerIp` captured at dispatch time and carried by the `InitializePayment` command
    (async-safe), stored as a `CustomerIp` VO **inside `CustomerReference`** (not flat on
    `Payment`); `CustomerIpResolver` lives in the Bridge but is called by user code when building
    the command, not by the handler or the gateway
  - **D4** - `orderType`/`shipIndicator` become enums (values confirmed in KB
    `payu-api-ref.yaml:7123-7139`), reversing decision #9 (YAGNI)
  - **D10/D11** - phparkitect rules for gateways/bridges; nested `.git` dirs removed;
    `vda-soft/paywire-core` added to `PayU/composer.json`
- Successor: [`2026-10-20-payu-order-create-completion.md`](2026-10-20-payu-order-create-completion.md)

---

## Testing Requirements

### Unit Tests (per VO / extension)

- Valid construction -> correct jsonSerialize() output
- Invalid construction -> Assert exception

### SubmitRequest Tests

- jsonSerialize() with core fields only matches minimal PayU payload
- with() adds/overrides extensions correctly; fragments merged into payload
- Both products and shoppingCarts serialized when present

### Integration Test

- Full SubmitPaymentHandler flow with mocked gateway -> PayU payload structure validated

---

## Out of Scope

- recurringCycle/recurringPeriod (not in API)
- readonly class migration (blocked by BeforeSubmit pattern)
- OpenTelemetry attributes on DTO (separate spec)
- PayU webhook handling (separate spec)
