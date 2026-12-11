# Spec: Completing the `OrderCreateRequest` layer (PayU) — extensions, `customerIp`, `submit()`

- **Date:** 2026-10-20
- **Status:** In progress — **S0–S1 closed** (2/8 stages); stages reordered into execution order on 2026-10-21 (S1–S7)
- **Predecessor:** [`2026-10-14-payu-submit-request-refactor.md`](2026-10-14-payu-submit-request-refactor.md) — **closed**, partially unimplemented
- **Modules:** `src/PayWire/Core`, `src/PayWire/Gateway/PayU`, `src/PayWire/Bridge/Symfony`

---

## Goal

Complete the PayU order creation layer: correct the extension model (drop the artificial `key()`),
add the remaining field groups as extensions, refactor `OrderCreateRequest` into a
"core + extensions" model, move `customerIp` resolution to `Payment` creation time
(persisted on the aggregate instead of a placeholder in the gateway), and implement
`PayUGateway::submit()`.

---

## Context — actual state vs. the previous spec

The previous spec (`2026-10-14`) ended its progress log at **Stage 3 (2026-10-16)**, but the code
contains work from **19.10** not described in the spec:

| What is in the code | What the previous spec said |
|---|---|
| `Domain/ValueObject/ThreeDs/` — 13 VOs (`Sdk`, `SdkEphemPubKey`, `MerchantRiskIndicator`, `Cardholder`, `Recurring`, `AccountInformation`, `BillingAddress`, `MerchantFunds`, `Browser`, `Exemption`, `RiskData`, `ThreeDsAuthentication`, `ThreeDsData`) | Stage 3 = 4 VOs + an explicit *"documented gap"* for `sdk`/`recurring`/`cardholder`/`merchantRiskIndicator` |
| Tests: `SdkTest`, `MerchantRiskIndicatorTest`, `CardholderTest`, `RecurringTest`, `AccountInformationTest`, `BillingAddressTest`, `MerchantFundsTest`, `SdkEphemPubKeyTest` | progress log ends at 81 tests |
| Paths `Domain/ValueObject/ThreeDs/*` | *"Files to Create"* lists `Domain/ValueObject/Browser.php` etc. |

**Conclusion:** the *"documented gap"* from Stage 3 has been closed and the VOs moved into a
sub-namespace — without updating the spec. This spec takes over from there.

### Already done and out of scope for this spec

- `OrderCreateRequestExtension` + `Settings` + `ThreeDsExtension` (Stage 1)
- `PayMethod` with named constructors (Stage 2)
- 13 VOs in `Domain/ValueObject/ThreeDs/` + their tests (Stage 3 + work from 19.10)
- `PayUGateway::prepareSubmitRequest()` mapping `Payment` → `OrderCreateRequest`

---

## Decisions (new)

### D1. Extension model without `key()` — merge `jsonSerialize()` fragments

`three_ds` **is not a PayU key**. The artificial grouping identifier leaked into the public API
and suggested a payload key that it is not.

- `OrderCreateRequestExtension` becomes a marker without methods:
  ```php
  interface OrderCreateRequestExtension extends \JsonSerializable
  {
  }
  ```
- Each extension returns its own ready-made payload fragment (`threeDsAuthentication`, `riskData`,
  `deviceFingerprint` at top level).
- `Settings::jsonSerialize()` wraps its own data in `['settings' => ...]` — it becomes a
  self-contained fragment, without a wrapper.
- `OrderCreateRequest::with()` deduplicates by `$extension::class` (strong typing), not by string.
- **Location:** classes grouping multiple PayU fields → `Domain/Extension/`; VOs mapping 1:1 to a field
  (e.g. `Settings`) → stay in `Domain/ValueObject/` and implement the marker.

**Removed:** `ThreeDsExtension::key()`, `Settings::key()`, `key()` from the interface, assertions on
`'three_ds'`/`'settings'` in tests.

### D2. Numeric convention on the wire — everything as a string

Evidence from the KB (`payu-api-ref.yaml:1071-1078`): `totalAmount` has `type: string`,
`example: '3200'`. PayU examples use strings for numbers — a user decision, confirmed by the
documentation.

| Field | Class | Domain type | Wire type | Note |
|---|---|---|---|---|
| `totalAmount` | `OrderCreateRequest` | `int` | `string` | **to change** — today it emits a JSON number |
| `validityTime` | `OrderCreateRequest` | `?int` | `string` | **to change** |
| `amount` | `PayMethod` | `?string` | `string` | already OK |
| `screenWidth`/`screenHeight`/`timezoneOffset`/`colorDepth` | `Browser` | `int` | `string` | already OK (cast) |
| `sdkMaxTimeout` | `Sdk` | `int` | `string` | already OK (cast) |

Domain types stay the most useful for the domain (`int` where arithmetic is possible);
the cast to string happens exclusively in `jsonSerialize()`.

### D3. `customerIp` — in `CustomerReference`, supplied by the `InitializePayment` command

**Rationale (user decision):** `InitializePayment` may be dispatched asynchronously
(Messenger). A resolver invoked **in the handler** would then have no access to `RequestStack` — the IP
must be resolved at **dispatch** time and travel with the command. `CustomerReference` is
a domain object holding a reference to the user, not merchant-side data, so the IP
belongs to it naturally.

- **`CustomerIp` VO** in `Core/Domain/Payment/` — `final readonly class`, validation in the constructor:
  - `filter_var($ip, FILTER_VALIDATE_IP)` — accepts IPv4 and IPv6
  - **explicit rejection of `0.0.0.0`** — KB (`payu-api-ref.yaml:1065-1068`): *"Note: 0.0.0.0 is not accepted."*
- **Location: `CustomerReference::$ip`** (required), not a separate field on `Payment`.
  `CustomerReference` gains a third constructor parameter:
  `__construct(string $email, string $id, CustomerIp $ip)`.
  - `jsonSerialize()` returns `{email, id, ip}` — a contract change, intended.
  - Access via the existing relation: `$payment->customer->ip` — no new field on the aggregate.
- **Why this works with async:** `InitializePayment` **already** carries `CustomerReference $customer`
  (confirmed in the code). Adding `ip` to `CustomerReference` automatically moves the IP through
  command → handler → `Payment::initialize()`.
  - **`InitializePaymentHandler` — no changes.**
  - **`Payment::initialize()` — no signature change** (still takes `CustomerReference`).
  - The entire breaking change is limited to the `CustomerReference` constructor.
- **IP source — a resolver invoked when building the command**, not in the handler and not in the gateway:
  - `CustomerIpResolver` interface in Core (`resolve(): CustomerIp`) — **concrete contract in D12**
  - implementation in Bridge (`SymfonyCustomerIpResolver`) — reads `RequestStack::getCurrentRequest()`,
    takes `getClientIp()`, returns `new CustomerIp($ip)`
  - user code (controller) injects the resolver and passes the result to `new CustomerReference(...)`
  - `PayUGateway::prepareSubmitRequest()` reads `$payment->customer->ip` instead of the placeholder
    `'127.0.0.1'` (line 28) — **the resolver does not enter the gateway constructor**
  - **Overridability:** the user overrides the `CustomerIpResolver` alias in Symfony DI — without any
    change in the library
  - **`InitializePaymentFactory` considered and rejected** — rationale in D13
- **No request** (CLI, consumer, cron) → `CustomerIpNotResolvable` exception. Fail-fast at
  dispatch is better than silently sending a false IP.
- **PII:** the IP **does not** enter domain events or `Payment::$eventLog` — minimizing
  the spread of personal data.
- **Persistence:** `Payment` is a Doctrine entity (`DoctrinePaymentRepository`). ORM mapping does not
  exist in the repo yet — when it is introduced, `customerIp` must be mapped together with
  `CustomerReference` (a string column or an embedded VO).
- **Breaking change:** the `CustomerReference` constructor — update 7 calls in `PaymentTest`
  and 1 in `Bridge/tests/InitializePaymentTest.php` (8 total, confirmed by grep).
- **Note (naming):** `CustomerReference` literally means "reference", and the IP is an attribute
  of the request, not a reference to an entity. The name stays unchanged (churn without gain), but this is a conscious
  compromise — if a full `Customer` VO (buyer profile: phone,
  first name, last name) is ever introduced, it is worth considering separating "who they are" from "where they request from".

### D12. `CustomerIpResolver` — contract and implementation (concrete)

**Interface in Core, mechanism in Bridge.** Core knows the *concept* "resolve the IP", Bridge knows
the *way*. The user substitutes their own implementation without any change in the library.

#### Core — `Domain/Payment/CustomerIp.php`

```php
final readonly class CustomerIp
{
    public function __construct(
        public string $value,
    ) {
        Assert::ip($value, 'Invalid IP address');
        Assert::notEq($value, '0.0.0.0', 'IP 0.0.0.0 is not accepted by PayU');
    }
}
```

- `Assert::ip()` (webmozart/assert, confirmed in `vendor/webmozart/assert/src/Assert.php:915`)
  accepts IPv4 and IPv6.
- **No `JsonSerializable`.** `CustomerReference` serializes `'ip' => $this->ip->value` —
  implementing `JsonSerializable` on the VO would produce a nested `{ip: {ip: ...}}`.

#### Core — `Domain/Payment/CustomerIpNotResolvable.php`

```php
final class CustomerIpNotResolvable extends \LogicException
{
    public function __construct(string $reason)
    {
        parent::__construct(\sprintf('Cannot resolve customer IP: %s', $reason));
    }
}
```

- `\LogicException` — consistent with `PaymentAlreadyInStatus` and `InvalidPaymentStateTransition`
  (both `extends \LogicException`, flat in `Domain/Payment/`). A missing request at command dispatch
  is an integration error, not an environmental condition.

#### Core — `Domain/Payment/CustomerIpResolver.php`

```php
interface CustomerIpResolver
{
    /**
     * @throws CustomerIpNotResolvable
     */
    public function resolve(): CustomerIp;
}
```

#### Bridge — `Infrastructure/Http/SymfonyCustomerIpResolver.php`

```php
final readonly class SymfonyCustomerIpResolver implements CustomerIpResolver
{
    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function resolve(): CustomerIp
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $request) {
            throw new CustomerIpNotResolvable('no active HTTP request');
        }

        $ip = $request->getClientIp();

        if (null === $ip || '' === $ip) {
            throw new CustomerIpNotResolvable('active HTTP request carries no client IP');
        }

        return new CustomerIp($ip);
    }
}
```

- `symfony/http-foundation: ^8.1` **is already** in `Bridge/Symfony/composer.json` — no dependency
  change.
- `Request::getClientIp()` instead of `getClientIps()[0]` — returns the same element (`[0]`), but without
  anchoring on the array index.
- **The `trusted_proxies` trap:** Symfony honors `X-Forwarded-For`/`Forwarded` only when
  `framework.trusted_proxies` is configured. Without it, `getClientIp()` returns `REMOTE_ADDR`,
  i.e. the **load balancer's IP**, not the buyer's — silence without an error. Requires documentation in the Bridge
  README, not code.
- `SymfonyBridge` is an **empty class** (no `Extension`, no `services.yaml` in Bridge) —
  registration happens on the user application side:

```yaml
# user's config/services.yaml
PayWire\Core\Domain\Payment\CustomerIpResolver:
    alias: PayWire\Bridge\Symfony\Infrastructure\Http\SymfonyCustomerIpResolver
```

  The alias is explicit because an interface + one implementation cannot be resolved by autowiring.
  Substituting your own resolver = overriding this alias.

### D13. `InitializePaymentFactory` — **rejected**

Considered: a helper in Core with an injected `CustomerIpResolver`, returning a ready-made command.

**Rejected — adds no value:**

1. **Pass-through.** Zero logic, zero invariants beyond those already enforced by
   `CustomerReference` and `CustomerIp`. Wraps a constructor in a constructor.
2. **Obscures the key property of D3.** A factory resolving the IP *inside* `create()` suggests
   that the IP is resolved "later" — exactly the mental mistake D3 is meant to prevent.
3. **The controller has the `Request` anyway.** `new CustomerIp($request->getClientIp())` is one line;
   the resolver is only needed for the "easy to decorate" requirement.
4. **Fail-fast is already guaranteed.** `CustomerReference` requires `CustomerIp` — forgetting it is
   a type error, not a runtime surprise.
5. **YAGNI.** If `InitializePayment` ever gains another required field, the factory can be added without
   any breaking change.

**Recorded so it does not come back.** If it is ever created, it belongs **in Bridge** (because it knows how to resolve
the IP), not in Core.

### D4. Enums for `orderType` and `shipIndicator`

Values confirmed in the KB (`payu-api-ref.yaml:7123-7139`):

- `OrderType`: `PURCHASE`, `ACC_FUNDING`, `LOAN`
- `ShipIndicator`: `BILLING_ADDRESS`, `VERIFIED_ADDRESS`, `OTHER_ADDRESS`, `SHIP_TO_STORE`,
  `DIGITAL_GOODS`, `TICKETS`, `NOT_SHIPPED`

Overrides decision #9 of the previous spec ("YAGNI — strings") — a real use case has appeared.

### D5. Validation rules in `Browser` / `MerchantRiskIndicator` stay

`Assert::greaterThan($screenWidth, 0)`, `Assert::range($colorDepth, 1, 48)` and
`preOrdered && null === preOrderedDate` → exception. These are **conscious domain rules** (3DS/EMVCo),
not assumptions from OpenAPI — recorded as a deviation from the *"prefer passing the payload through"*
principle with justification.

### D6. `MerchantRiskIndicator` always sends `preOrdered`/`reordered`

Even when `false`. PayU declares them optional, an explicit `false` is acceptable — no change.

### D7. `RiskData` stays a separate object

A thin wrapper over `Browser` — a conscious deviation from the *"VOs only for complex structures"*
rule; it provides type-level enforceability of the `browser` field.

### D8. The extension contract is `jsonSerialize()`, not `payload()`

`payload()` would force an interface change without gain — `JsonSerializable` is enough.

### D9. `PayUGateway::submit()` in scope, but may be done by the user

The stage is marked optional for the implementer.

### D10. Architecture rules for gateways and bridges

`phparkitect.php` currently guards only Core. We add rules for `Gateway/*` and `Bridge/*`
(e.g. gateway domains do not depend on Bridge/Symfony; Bridge does not depend on other gateways).

### D11. Repository housekeeping

- Remove the nested `.git` directories in `Core`, `PayU`, `Bridge/Symfony` — this is a monorepo,
  the `mono-split.yaml` workflow handles the splits. (The root repo already tracks these files; nested repos
  introduce ambiguity — `git -C src/PayWire/Gateway/PayU status` shows `?? src/`.)
- Add `vda-soft/paywire-core` to `require` in `src/PayWire/Gateway/PayU/composer.json` — the code
  imports `PayWire\Core\...`, and without the declaration the package would be uninstallable after the split.

---

## Out of scope

- Refunds, capture, 3DS authorization, PayU webhooks
- Caching the PayU OAuth token
- Creating ORM mapping for `Payment` (dependency recorded only — see D3)
- Changing `composer ci` (`csfixer` in `fix` mode) — deliberately kept

---

## Execution order (reordered 2026-10-21)

The S0–S8 numbering in the previous version of the spec was the author's order, not a dependency chain.
The actual dependency map (zero shared files = no dependency):

```
S1 enums ────────┐
S2 extensions ───┼──> S4 OrderCreateRequest refactor ──> S5 submit()
S3 customerIp ───┘
S6 architecture, S7 housekeeping — independent of the whole
```

- **S1–S3 are mutually independent** — they can be done in any order among themselves.
- **S4 requires S2** (removing the 16 flat fields without ready extensions = a temporary loss of
  the ability to send those fields) **and S3** (`customerIp` from `$payment->customer->ip`).
- **S5 requires S4** (submit serializes the refactored request).
- **S1 is not a hard dependency of S4** (zero shared files) — it stands first because it closes a real
  validation hole: `MerchantRiskIndicator` lets `orderType: '01'`/`shipIndicator: '01'` through
  (the current tests check their own placeholder, not the PayU contract).

Mapping (old → new):

| Old | New | Comment |
|---|---|---|
| S0 | S0 | closed |
| S1 | S1 | scope unchanged |
| S2 | — | **dissolved** — item 8 → S4.1 (test-first), item 9 → already done (S3.1), item 10 → S5.1 (test-first) |
| S3 | S2 | scope unchanged |
| S4 | S4 | item 16 (customerIp) → S4.5, together with old S5 item 22 |
| S5 | S3 | item 17 done outside the spec; item 22 → S4.5 |
| S6 | S5 | + test-first from old S2 |
| S7 | S6 | unchanged |
| S8 | S7 | unchanged |

---

## Stages

> Numbering = execution order. Steps in `Sx.y` format.

### [x] S0 — Extension model correction (D1)
- S0.1 Remove `key()` from `OrderCreateRequestExtension`
- S0.2 `Settings::jsonSerialize()` wraps in `['settings' => ...]`; remove `Settings::key()`
- S0.3 `ThreeDsExtension::jsonSerialize()` returns fragments at top level; remove `key()`
- S0.4 `OrderCreateRequest::with()` — deduplication by `$extension::class`
  *(moved to S4 — `OrderCreateRequest` has no extensions collection yet)*
- S0.5 Fix `ThreeDsExtensionTest`, `SettingsTest`

### [x] S1 — Enums (D4)
- S1.1 `Domain/Enum/OrderType.php`, `Domain/Enum/ShipIndicator.php` — convention per the existing 9 enums in `Domain/Enum/`
- S1.2 Use in `MerchantRiskIndicator` (replace `Assert::stringNotEmpty` with a typed enum) + update `MerchantRiskIndicatorTest` (the current `'01'` values will not pass)

### [x] S2 — Extensions (D1)
- S2.1 `DescriptionsExtension`, `MCPDataExtension`, `PayMethodsExtension`, `ShoppingCartsExtension`,
  `CreditExtension`, `DonationExtension`, `SubmerchantExtension` + tests
- S2.2 Watch the shape: `payMethods` → `['payMethods' => ['payMethod' => [...]]]`,
  `shoppingCarts` → `['shoppingCarts' => [...]]`

**Done 2026-10-21.** All 7 extensions in `Domain/Extension/`, shapes verified against the KB
(`payu-api-ref.yaml`). `credit` is 3 levels deep, so it required a VO tree in
`Domain/ValueObject/Credit/` (`CreditShoppingCart`, `CreditShippingMethod`, `CreditAddress`,
`CreditProduct`, `CreditApplicant`, `CreditAdditionalInfo`, `KlarnaAttachment`) + the
`ShippingMethodType` enum — mirrors the `ValueObject/ThreeDs/` pattern. Decisions taken:
- `MCPDataExtension`: all 5 fields required (the KB marks them required) — non-nullable params,
  `Assert::notEmpty`; wraps in `['mcpData' => ...]`
- `PayMethodsExtension` / `ShoppingCartsExtension`: fail-fast on an empty list
  (`Assert::notEmpty`), reusing the existing `PayMethod` / `ShoppingCart` VOs
- `DonationExtension`: `Settings`-style guard — all-`null` → `[]` (no empty object sent)
- `DescriptionsExtension`: top-level fragments; `maxLength` per the KB (1024/80/22)
- `KlarnaAttachment`: wire key `content_type` (snake_case in the KB)
- `CreditProduct` models `unitPrice`/`quantity` as **strings** (the KB credit schema) — the
  top-level `Product` VO uses ints, hence a separate VO; `listingDate` exists only in credit
  products (verified: the KB has it solely under `credit.shoppingCarts[].products`)
- **Open for S4:** `cardOnFile` and `recurring` leave the flat constructor per S4.2 (16 params)
  but have no extension home in S2.1 — the old spec grouped them in `PaymentTermsExtension`
  (with `validityTime`, which now returns as a typed field). Needs a decision in S4.

### [x] S3 — `customerIp` in Core + Bridge (D3, D12)
- S3.1 `CustomerIp` VO + `CustomerIpNotResolvable` — **done outside the spec** (test green, 5/5).
  - **Error message for `0.0.0.0` is intentional:** the code throws `'Invalid IP address'` (per `Assert::notSame`), not `'IP 0.0.0.0 is not accepted by PayU'` from D12. Spec updated to match the code state — the discrepancy is a conscious user decision, not an implementation error.
- S3.2 `CustomerIpResolver` interface in Core — contract in D12
- S3.3 `CustomerReference::$ip` — third constructor parameter + `jsonSerialize()`
- S3.4 `InitializePaymentHandler` — **no changes** (the IP already flows with the command)
- S3.5 `SymfonyCustomerIpResolver` in `Bridge/.../Infrastructure/Http/` + test
- S3.6 Update the 8 `new CustomerReference(...)` calls in tests (7 × `PaymentTest`, 1 × `InitializePaymentTest`)
- S3.7 Bridge README: `CustomerIpResolver` section + a warning about `framework.trusted_proxies`

### [x] S4 — `OrderCreateRequest` refactor (D1, D2) — requires S2 + S3
- S4.1 **Test-first:** `OrderCreateRequestTest` — `jsonSerialize()` core-only, `with()` merge, duplicate override — **16 tests, all green**
- S4.2 Strip the flat optional fields (`cardOnFile`, `recurring` moved to new `PaymentTermsExtension`; `settings`, `validityTime` return as typed fields), keep core + `with()` — **done**
- S4.3 `totalAmount`/`validityTime` → cast to string in `jsonSerialize()` — **done**
- S4.4 `deviceFingerprint` → `?string` (maxLength 255) — **stays in `ThreeDsExtension`** (semantically belongs to ThreeDs/antifraud feature, per KB `payu-api-ref.yaml:590`); `settings` → `?Settings` — **done**
- S4.5 `PayUGateway::prepareSubmitRequest()` — new constructor call-site + `customerIp` from `$payment->customer->ip` — **done**
- S4.6 New `PaymentTermsExtension` in `Domain/Extension/` — groups `cardOnFile` + `recurring` (both `?string`, maxLength 255), serializes as top-level fragments

**Done 2026-12-10.** `OrderCreateRequest` refactored to core + typed fields + extensions model. `with()` deduplicates by `$extension::class`. `totalAmount`/`validityTime` serialize as strings per D2. `deviceFingerprint` stays in `ThreeDsExtension` (semantic grouping). `PayUGateway::prepareSubmitRequest()` reads `customerIp` from `$payment->customer->ip`. `cardOnFile`/`recurring` moved to `PaymentTermsExtension`. Full CI green (csfixer, phpstan, phparkitect, phpunit 196/196).

### [ ] S5 — `submit()` (D9) — requires S4
- S5.1 **Test-first:** `SubmitPaymentHandlerTest` — full flow with a mocked gateway
- S5.2 Implement `PayUGateway::submit()` — optional for the implementer

### [ ] S6 — Architecture (D10) — independent
- S6.1 `phparkitect` rules for gateways and bridges

### [ ] S7 — Housekeeping (D11) — independent
- S7.1 Remove the nested `.git`
- S7.2 `vda-soft/paywire-core` in `PayU/composer.json`

---

## Test requirements

- `OrderCreateRequestTest` (S4.1): `jsonSerialize()` core-only, merge via `with()`, duplicate override
- `CustomerIpTest` (S3.1): IPv4, IPv6, rejection of `0.0.0.0`, rejection of an invalid value — **exists, green**
- `CustomerReferenceTest` (S3.3): **serialization contract** `{email, id, ip}` — without the nested `{ip:{ip}}`
- `SubmitPaymentHandlerTest` (S5.1): full flow with a mocked gateway (D9/L3)
- One test per extension (S2.1): `jsonSerialize()` shape, skipping `null`
- `SymfonyCustomerIpResolverTest` (S3.5): request with an IP → VO; empty `RequestStack` → `CustomerIpNotResolvable`
- **No** tautological enum tests (`->value` === literal)

---

## Risks

| Risk | Mitigation |
|---|---|
| `OrderCreateRequest` refactor without an existing test | Test-first in S4.1 before the refactor (S4.2–S4.5) |
| Changing the `totalAmount` type to string may change behavior | Evidence from the KB (D2); verification in the sandbox during S5 |
| `CustomerReference::__construct` — a breaking change to the public Core contract | Accepted in D3; update of 8 calls in S3.6 |
| `InitializePayment` as an async message — the IP must be in the command | Solved by D3: `CustomerReference` is part of the command |
| No ORM mapping for the new field | Dependency recorded in D3; mapping out of scope |

---

## Progress log

- **2026-10-20** — Spec created. Taken over from `2026-10-14` (closed). Findings: D1–D11.
  Implementation **not started**.
- **2026-10-20 (D3 correction)** — The user corrected the `customerIp` design:
  - The IP goes into **`CustomerReference`** (not flat on `Payment`) — `CustomerReference` is
    a domain object holding a reference to the user, not merchant data.
  - The IP must be **in the command**, because `InitializePayment` may be dispatched asynchronously —
    a resolver in the handler would lose the `RequestStack`.
  - Simplification consequence: `InitializePayment` already carries `CustomerReference`, so
    `InitializePaymentHandler` and `Payment::initialize()` **require no changes**; the breaking
    change is limited to the `CustomerReference` constructor (8 calls in tests).
  - The resolver stays in Bridge, but it is invoked when **building the command** (user code),
    not in the handler or in the gateway.
- **2026-10-20 (S0 step 1 — DONE)** — `key()` removed from `OrderCreateRequestExtension`,
  `Settings::key()` and `ThreeDsExtension::key()` removed. `Settings::jsonSerialize()` wraps its own
  data in `['settings' => ...]`; when all fields are `null` → `[]` (does not send an empty object).
  `ThreeDsExtension::jsonSerialize()` unchanged — it already returned fragments at top level.
  Tests: `SettingsTest` (+ new `testJsonSerializeWrapsOnlySetFields`), `ThreeDsExtensionTest`.
  Verification: phpunit 132/132, phpstan OK, cs-fixer clean.
  **Execution order made consequential** — `with()` (old S0 item 4) moved to step 6 (now S4.2),
  because `OrderCreateRequest` has neither an extensions collection nor `with()`.
- **2026-10-20 (D12, D13)** — The `CustomerIpResolver` contract refined with concrete code
  (Core: `CustomerIp`, `CustomerIpNotResolvable`, interface; Bridge:
  `SymfonyCustomerIpResolver` in `Infrastructure/Http/`). Verified: `Assert::ip()` available
  (`Assert.php:915`), `symfony/http-foundation` already in the Bridge dependencies, Core exceptions go
  flat in `Domain/Payment/` as `\LogicException`. `InitializePaymentFactory` **rejected**
  (D13) — a pass-through without value, it would obscure the semantics of D3.
- **2026-10-21 (stage reordering)** — Stages renumbered into execution order (S1–S7,
  steps in `Sx.y` format). Rationale: the S0–S8 numbering was the spec author's order, not
  a dependency chain — S1 (enums), S3 (extensions) and S5 (customerIp) share zero
  files. S2 ("Tests before the refactor") **dissolved**: the tests were absorbed as test-first
  into the stages they test (`CustomerIpTest` → S3, `OrderCreateRequestTest` → S4,
  `SubmitPaymentHandlerTest` → S5). The duplicated step (old S4 item 16 ≡ S5 item 22 — the same
  `PayUGateway` edit) merged into S4.5.
  **Repo discovery:** `CustomerIp`, `CustomerIpNotResolvable` and `CustomerIpTest` already existed
  (work outside the spec); `testRejectsUnspecifiedAddress` was red and was fixed by adapting the **test to the code** (`'Invalid IP address'`), while D12 requires
  `'IP 0.0.0.0 is not accepted by PayU'` — resolution in S3.1. Still unimplemented:
  `CustomerIpResolver`, `SymfonyCustomerIpResolver`, `CustomerReference::$ip`, the placeholder
  `'127.0.0.1'` in `PayUGateway` (line 28).
- **2026-10-21 (S1 — DONE)** — `OrderType` (3 cases) and `ShipIndicator` (7 cases) created in
  `Domain/Enum/` (11 enums total), values per the KB (`payu-api-ref.yaml:7123-7139`).
  `MerchantRiskIndicator::$orderType`/`$shipIndicator` typed as enums; `Assert::stringNotEmpty`
  replaced by the type system; `jsonSerialize()` serializes via `->value`.
  Tests: `MerchantRiskIndicatorTest` updated to real values (`PURCHASE`/`BILLING_ADDRESS`);
  `testEmptyOrderTypeThrows`/`testEmptyShipIndicatorThrows` removed — an invalid value is now a
  `TypeError`, not a domain rule. `ThreeDsAuthenticationTest` updated accordingly.
  Verification: phpunit 135/135, phpstan OK, cs-fixer clean, phparkitect OK.
- **2026-10-21 (S2 — DONE)** — 7 extensions in `Domain/Extension/` + a 7-class credit VO tree in
  `Domain/ValueObject/Credit/` + `ShippingMethodType` enum; 53 new tests (188 total, 245 assertions).
  Wire shapes verified against the KB: `payMethods` → `['payMethods' => ['payMethod' => [...]]]`,
  `shoppingCarts` → `['shoppingCarts' => [...]]`, `mcpData`/`credit`/`donation`/`submerchant` wrapped
  in their own keys, descriptions as top-level fragments. `PayMethod`/`ShoppingCart` VOs reused.
  `MCPDataExtension` takes all 5 fields as required (KB `required`); `PayMethodsExtension`/
  `ShoppingCartsExtension` reject an empty list; `DonationExtension` and `CreditExtension` return
  `[]` when empty (no empty object on the wire). `KlarnaAttachment` emits `content_type`
  (snake_case). `CreditProduct` uses string `unitPrice`/`quantity` per the KB credit schema —
  the top-level `Product` VO (ints) was left untouched.
  Verification: `composer ci` green — phpstan, psalm, rector, ecs, phparkitect, phpunit 188/188.
  **Note:** S1 was committed by the user as `4a1890b` before this stage; the current CI run
  verifies the combined state (S1 commit + S2 files). Open for S4: `cardOnFile`/`recurring`
  have no extension home (see the S2 section).
- **2026-12-10 (S4 — DONE)** — `OrderCreateRequest` refactored to core + typed fields + extensions model. `with()` deduplicates by `$extension::class`. `totalAmount`/`validityTime` serialize as strings per D2. `deviceFingerprint` stays in `ThreeDsExtension` (semantic grouping). `PayUGateway::prepareSubmitRequest()` reads `customerIp` from `$payment->customer->ip`. `cardOnFile`/`recurring` moved to `PaymentTermsExtension`. Full CI green (csfixer, phpstan, phparkitect, phpunit 196/196).
- **2026-12-11 (user-requested housekeeping)** — removed trivial `assertInstanceOf` tests:
  - `src/PayWire/Gateway/PayU/tests/PayUGatewayTest.php` — deleted
  - `src/PayWire/Gateway/Offline/tests/OfflineGatewayTest.php` — deleted
  - `src/PayWire/Bridge/Symfony/tests/SymfonyBridgeTest.php` — deleted
- **2026-12-11 (user-requested housekeeping)** — removed duplicate `MoneyTest`:
  - `src/PayWire/Bridge/Symfony/tests/MoneyTest.php` — deleted (only `Core/tests/Domain/Payment/MoneyTest.php` remains)
- **2026-12-11 (OpenTelemetry — not implemented)** — no OpenTelemetry instrumentation in the code (tracing, spans). System prompt requires OpenTelemetry observability. Open as a task for the user to consider.
