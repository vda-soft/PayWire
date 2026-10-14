# Spec: PayU SubmitRequest Refactor

**Date**: 2026-10-14  
**Status**: Planned  
**Author**: Grilling session outcome

---

## Context

`OrderCreateRequest` is the PayU-specific implementation of `CoreSubmitRequest` (marker interface). It serializes to PayU OrderCreateRequest JSON. Current issues:
- 7 optional `array<string,mixed>` fields with zero validation
- No extension mechanism for future PayU fields
- `products` + `shoppingCarts` both allowed (PayU decides)
- Mutable `final class` (required for `BeforeSubmit` event mutation)

---

## Decisions

### 1. Class Mutability
**Keep**: `final class` with `public` properties (not `readonly`).
**Reason**: `BeforeSubmit` event allows clients to mutate request before submission. `readonly` + `clone with` would work but requires changing all existing/future listeners.

### 2. Optional Arrays → Typed Value Objects (7 VOs)
Create in `src/PayWire/Gateway/PayU/src/Domain/ValueObject/`:

| VO | PayU Field | Key Validation |
|----|------------|----------------|
| `Settings` | `settings` | `invoiceDisabled`, `payMethodSelectDisabled` |
| `McpData` | `mcpData` | Marketplace data structure |
| `ThreeDsAuthentication` | `threeDsAuthentication` | `eci`, `cavv`, `xid`, `version`, `directoryServerId` (required for 3DS2) |
| `RiskData` | `riskData` | Fraud scoring fields |
| `Credit` | `credit` | Installment/credit data |
| `Submerchant` | `submerchant` | Marketplace sub-merchant data |
| `DeviceFingerprint` | `deviceFingerprint` | `deviceId`, `deviceType` (enum), `ipAddress`, `userAgent` |

**Each VO**:
- `final readonly class` implementing `JsonSerializable`
- Constructor with Webmozart Assert validation
- `jsonSerialize()` → PayU-ready array
- `static fromArray(array): self` factory

### 3. Extension Points (`PayUExtension`)
**Interface** in `src/PayWire/Gateway/PayU/src/Domain/PayUExtension.php`:
```php
interface PayUExtension {
    public function key(): string;           // e.g. 'threeDsAuthentication'
    public function jsonSerialize(): array;  // PayU payload fragment
}
```

**SubmitRequest changes**:
```php
/** @var array<string, PayUExtension> */
public array $extensions = [];

public function withExtension(PayUExtension $ext): self {
    return $this->with(extensions: [...$this->extensions, $ext->key() => $ext]);
}
```

**jsonSerialize()**: merges all extensions by key.

**Each VO implements `PayUExtension`** (returns its key).

### 4. products vs shoppingCarts
**No XOR enforcement**. Both fields remain, both serialized if present. PayU validates.

### 5. extOrderId
Use `$payment->paymentId` (UUID v7) — already available, no generator needed.

### 6. Recurring Fields
**Do not add** `recurringCycle`/`recurringPeriod` — not present in PayU v2.1 OrderCreateRequest.

### 7. customerIp Resolution
**Service Interface** in Core: `CustomerIpResolver` with `resolve(): string`.
**Symfony Bridge implementation** uses `Request::getClientIps()` with `trusted_proxies`/`trusted_headers` from `framework.yaml`.
**BeforeSubmit** event allows override.

### 8. DeviceFingerprint Validation
In VO constructor: `deviceId` (non-empty, max 255), `deviceType` (enum: PHONE|TABLET|DESKTOP|OTHER), `ipAddress` (valid IP), `userAgent` (non-empty, max 512). Sanitization: `trim`, `strip_tags`.

---

## Files to Create/Modify

### New Files
1. `src/PayWire/Gateway/PayU/src/Domain/ValueObject/Settings.php`
2. `src/PayWire/Gateway/PayU/src/Domain/ValueObject/McpData.php`
3. `src/PayWire/Gateway/PayU/src/Domain/ValueObject/ThreeDsAuthentication.php`
4. `src/PayWire/Gateway/PayU/src/Domain/ValueObject/RiskData.php`
5. `src/PayWire/Gateway/PayU/src/Domain/ValueObject/Credit.php`
6. `src/PayWire/Gateway/PayU/src/Domain/ValueObject/Submerchant.php`
7. `src/PayWire/Gateway/PayU/src/Domain/ValueObject/DeviceFingerprint.php`
8. `src/PayWire/Gateway/PayU/src/Domain/PayUExtension.php`

### Modified Files
1. `../../src/PayWire/Gateway/PayU/src/Domain/OrderCreateRequest.php`
   - Replace 7 `?array` properties with typed VO properties (`?Settings`, `?ThreeDsAuthentication`, etc.)
   - Add `extensions` array + `withExtension()` method
   - Update `jsonSerialize()` to use VO serialization + merge extensions
   - Keep `products` + `shoppingCarts` as-is

2. `src/PayWire/Core/src/Application/Command/SubmitPaymentHandler.php` (or wherever `customerIp` is set)
   - Inject `CustomerIpResolver` interface
   - Resolve IP before creating `OrderCreateRequest`

### New Interface (Core)
- `src/PayWire/Core/src/Domain/Shared/CustomerIpResolver.php`

### Bridge Implementation (Symfony)
- `src/PayWire/Bridge/Symfony/Service/CustomerIpResolver.php`

---

## Testing Requirements

### Unit Tests (per VO)
- Valid construction → correct `jsonSerialize()` output
- Invalid construction → Assert exception
- `fromArray()` roundtrip

### SubmitRequest Tests
- `jsonSerialize()` with all VOs + extensions matches PayU sandbox payload
- `withExtension()` adds/overrides correctly
- Both `products` and `shoppingCarts` serialized when present

### Integration Test
- Full `SubmitPaymentHandler` flow with mocked gateway → PayU payload structure validated

---

## Rollout Plan

1. Create 7 VOs + `PayUExtension` interface (independent, no SubmitRequest changes)
2. Update `OrderCreateRequest` to use VOs + extensions
3. Add `CustomerIpResolver` interface + Symfony implementation
4. Wire in `SubmitPaymentHandler`
5. Run test suite (`composer phpunit`), static analysis (`composer phpstan`), architecture check (`composer architecture`)

---

## Out of Scope

- `recurringCycle`/`recurringPeriod` (not in API)
- `readonly class` migration (blocked by BeforeSubmit pattern)
- OpenTelemetry attributes on DTO (separate spec)
- PayU webhook handling (separate spec)