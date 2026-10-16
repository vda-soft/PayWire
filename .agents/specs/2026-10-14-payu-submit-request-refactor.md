# Spec: PayU SubmitRequest Refactor

**Date**: 2026-10-14
**Status**: In Progress
**Author**: Grilling session outcome
**Last updated**: 2026-10-16 - verification against PayU API v2.1 and codebase; decisions P1-P3; minimal core + OrderCreateRequestExtension design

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
| OrderType | PURCHASE, ACC_FUNDING, LOAN |
| ShipIndicator | BILLING_ADDRESS, VERIFIED_ADDRESS, OTHER_ADDRESS, SHIP_TO_STORE, DIGITAL_GOODS, TICKETS, NOT_SHIPPED |

Location: src/PayWire/Gateway/PayU/src/Domain/Enum/.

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
- [ ] Stage 2 - Enums (PayMethodType and others) + integration with PayMethod
- [ ] Stage 3 - 3DS VOs: Browser, ThreeDsAuthentication, RiskData + ThreeDsExtension
- [ ] Stage 4 - Remaining extensions: Descriptions, PaymentTerms, Marketplace, Credit, Donation, PayMethods, ShoppingCarts
- [ ] Stage 5 - Refactor OrderCreateRequest (minimal core + extensions) + update PayUGateway
- [ ] Stage 6 - customerIp: Core interface + Bridge implementation + PayUGateway wiring
- [ ] Stage 7 - Tests + full verification (composer ci)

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
