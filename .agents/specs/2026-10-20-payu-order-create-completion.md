# Spec: Dokończenie warstwy `OrderCreateRequest` (PayU) — extensions, `customerIp`, `submit()`

- **Data:** 2026-10-20
- **Status:** Zaplanowane — **niezaimplementowane** (czeka na sygnał do kodowania)
- **Poprzednik:** [`2026-10-14-payu-submit-request-refactor.md`](2026-10-14-payu-submit-request-refactor.md) — **zamknięty**, częściowo niezrealizowany
- **Moduły:** `src/PayWire/Core`, `src/PayWire/Gateway/PayU`, `src/PayWire/Bridge/Symfony`

---

## Cel

Dokończyć warstwę tworzenia zamówienia PayU: skorygować model extension (usunięcie sztucznego `key()`),
dodać pozostałe grupy pól jako extensions, zrefaktoryzować `OrderCreateRequest` do modelu
„core + extensions", przenieść pobieranie `customerIp` do momentu tworzenia `Payment`
(zapis w agregacie zamiast placeholder'a w gateway), oraz zaimplementować `PayUGateway::submit()`.

---

## Kontekst — stan faktyczny vs. poprzedni spec

Poprzedni spec (`2026-10-14`) zakończył progress log na **Stage 3 (2026-10-16)**, ale kod zawiera
prace z **19.10**, nieopisane w spec:

| Co jest w kodzie | Co mówił poprzedni spec |
|---|---|
| `Domain/ValueObject/ThreeDs/` — 13 VO (`Sdk`, `SdkEphemPubKey`, `MerchantRiskIndicator`, `Cardholder`, `Recurring`, `AccountInformation`, `BillingAddress`, `MerchantFunds`, `Browser`, `Exemption`, `RiskData`, `ThreeDsAuthentication`, `ThreeDsData`) | Stage 3 = 4 VO + jawny *„documented gap"* dla `sdk`/`recurring`/`cardholder`/`merchantRiskIndicator` |
| Testy: `SdkTest`, `MerchantRiskIndicatorTest`, `CardholderTest`, `RecurringTest`, `AccountInformationTest`, `BillingAddressTest`, `MerchantFundsTest`, `SdkEphemPubKeyTest` | progress log kończy się na 81 testach |
| Ścieżki `Domain/ValueObject/ThreeDs/*` | *„Files to Create"* wymienia `Domain/ValueObject/Browser.php` itd. |

**Wniosek:** *„documented gap"* ze Stage 3 został zamknięty, VO przeniesione do sub-namespace'u —
bez aktualizacji speca. Niniejszy spec przejmuje dalece.

### Co jest już zrobione i nie wchodzi w zakres tego specu

- `OrderCreateRequestExtension` + `Settings` + `ThreeDsExtension` (Stage 1)
- `PayMethod` z named constructors (Stage 2)
- 13 VO w `Domain/ValueObject/ThreeDs/` + ich testy (Stage 3 + robota z 19.10)
- `PayUGateway::prepareSubmitRequest()` mapujący `Payment` → `OrderCreateRequest`

---

## Decyzje (nowe)

### D1. Model extension bez `key()` — merge fragmentów `jsonSerialize()`

`three_ds` **nie jest kluczem PayU**. Sztuczny identyfikator grupujący wyciekał do publicznego API
i sugerował klucz payloadu, którym nie jest.

- `OrderCreateRequestExtension` staje się markerem bez metod:
  ```php
  interface OrderCreateRequestExtension extends \JsonSerializable
  {
  }
  ```
- Każdy extension sam zwraca gotowy fragment payloadu (`threeDsAuthentication`, `riskData`,
  `deviceFingerprint` na top-level).
- `Settings::jsonSerialize()` owija własne dane w `['settings' => ...]` — staje się samodzielnym
  fragmentem, bez wrappera.
- `OrderCreateRequest::with()` deduplikuje po `$extension::class` (silne typowo), nie po stringu.
- **Lokalizacja:** klasy grupujące wiele pól PayU → `Domain/Extension/`; VO mapujące 1:1 na pole
  (np. `Settings`) → zostaje w `Domain/ValueObject/` i implementuje marker.

**Usuwane:** `ThreeDsExtension::key()`, `Settings::key()`, `key()` z interfejsu, asercje na
`'three_ds'`/`'settings'` w testach.

### D2. Konwencja numeryczna na przewodzie — wszystko jako string

Dowód z KB (`payu-api-ref.yaml:1071-1078`): `totalAmount` ma `type: string`, `example: '3200'`.
Przykłady PayU używają stringów dla liczb — decyzja użytkownika, potwierdzona dokumentacją.

| Pole | Klasa | Typ domenowy | Typ na przewodzie | Uwaga |
|---|---|---|---|---|
| `totalAmount` | `OrderCreateRequest` | `int` | `string` | **do zmiany** — dziś wychodzi liczba JSON |
| `validityTime` | `OrderCreateRequest` | `?int` | `string` | **do zmiany** |
| `amount` | `PayMethod` | `?string` | `string` | już OK |
| `screenWidth`/`screenHeight`/`timezoneOffset`/`colorDepth` | `Browser` | `int` | `string` | już OK (cast) |
| `sdkMaxTimeout` | `Sdk` | `int` | `string` | już OK (cast) |

Typy domenowe zostają najużyteczniejsze dla domeny (`int` tam, gdzie możliwa arytmetyka);
cast do stringa odbywa się wyłącznie w `jsonSerialize()`.

### D3. `customerIp` — w `CustomerReference`, dostarczany commandem `InitializePayment`

**Uzasadnienie (decyzja użytkownika):** `InitializePayment` może być dispatchowany asynchronicznie
(Messenger). Resolver wywołany **w handlerze** nie miałby wtedy dostępu do `RequestStack` — IP musi
być rozstrzygnięte w momencie **dispatchu** i nieść się z commandem. `CustomerReference` jest
obiektem domenowym trzymającym referencję do użytkownika, a nie danymi po stronie merchanta, więc IP
należy do niego naturalnie.

- **VO `CustomerIp`** w `Core/Domain/Payment/` — `final readonly class`, walidacja w konstruktorze:
  - `filter_var($ip, FILTER_VALIDATE_IP)` — akceptuje IPv4 i IPv6
  - **jawne odrzucenie `0.0.0.0`** — KB (`payu-api-ref.yaml:1065-1068`): *„Note: 0.0.0.0 is not accepted."*
- **Miejsce: `CustomerReference::$ip`** (wymagane), a nie osobne pole na `Payment`.
  `CustomerReference` zyskuje trzeci parametr konstruktora:
  `__construct(string $email, string $id, CustomerIp $ip)`.
  - `jsonSerialize()` zwraca `{email, id, ip}` — zmiana kontraktu, zamierzona.
  - Dostęp przez istniejącą relację: `$payment->customer->ip` — bez nowego pola na agregacie.
- **Dlaczego to działa z async:** `InitializePayment` **już** nosi `CustomerReference $customer`
  (potwierdzone w kodzie). Dodanie `ip` do `CustomerReference` automatycznie przenosi IP przez
  command → handler → `Payment::initialize()`.
  - **`InitializePaymentHandler` — bez zmian.**
  - **`Payment::initialize()` — bez zmian sygnatury** (nadal przyjmuje `CustomerReference`).
  - Cała zmiana łamiąca ogranicza się do konstruktora `CustomerReference`.
- **Źródło IP — resolver wywoływany przy budowaniu commanda**, nie w handlerze i nie w gateway:
  - interfejs `CustomerIpResolver` w Core (`resolve(): CustomerIp`) — **konkretny kontrakt w D12**
  - implementacja w Bridge (`SymfonyCustomerIpResolver`) — czyta `RequestStack::getCurrentRequest()`,
    bierze `getClientIp()`, zwraca `new CustomerIp($ip)`
  - kod użytkownika (kontroler) wstrzykuje resolver i przekazuje wynik do `new CustomerReference(...)`
  - `PayUGateway::prepareSubmitRequest()` czyta `$payment->customer->ip` zamiast placeholder'a
    `'127.0.0.1'` (linia 28) — **resolver nie wchodzi do konstruktora gateway**
  - **Nadpisywalność:** użytkownik nadpisuje alias `CustomerIpResolver` w Symfony DI — bez żadnej
    zmiany w bibliotece
  - **`InitializePaymentFactory` rozważone i odrzucone** — uzasadnienie w D13
- **Brak requestu** (CLI, konsumer, cron) → wyjątek `CustomerIpNotResolvable`. Fail-fast przy
  dispatchu jest lepszy niż ciche wysłanie fałszywego IP.
- **PII:** IP **nie** trafia do domenowych eventów ani do `Payment::$eventLog` — minimalizacja
  rozprzestrzeniania danych osobowych.
- **Persystencja:** `Payment` jest encją Doctrine (`DoctrinePaymentRepository`). Mapowanie ORM nie
  istnieje jeszcze w repo — gdy zostanie wprowadzone, `customerIp` musi być zmapowane razem z
  `CustomerReference` (kolumna string albo embedded VO).
- **Zmiana łamiąca:** konstruktor `CustomerReference` — aktualizacja 7 wywołań w `PaymentTest`
  oraz 1 w `Bridge/tests/InitializePaymentTest.php` (łącznie 8, potwierdzone grep'em).
- **Uwaga (nazewnictwo):** `CustomerReference` dosłownie znaczy „referencja", a IP jest atrybutem
  żądania, nie referencją do encji. Nazwa zostaje bez zmiany (churn bez zysku), ale jest to świadomy
  kompromis — przy ewentualnym wprowadzeniu pełnego VO `Customer` (profil kupującego: telefon,
  imię, nazwisko) warto rozważyć rozdzielenie „kim jest" od „skąd żąda".

### D12. `CustomerIpResolver` — kontrakt i implementacja (konkret)

**Interfejs w Core, mechanizm w Bridge.** Core zna *pojęcie* „rozstrzygnij IP", Bridge zna
*sposób*. Użytkownik podstawia własną implementację bez zmiany w bibliotece.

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

- `Assert::ip()` (webmozart/assert, potwierdzone w `vendor/webmozart/assert/src/Assert.php:915`)
  akceptuje IPv4 i IPv6.
- **Bez `JsonSerializable`.** `CustomerReference` serializuje `'ip' => $this->ip->value` —
  zaimplementowanie `JsonSerializable` na VO wyprodukowałoby zagnieżdżenie `{ip: {ip: ...}}`.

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

- `\LogicException` — spójnie z `PaymentAlreadyInStatus` i `InvalidPaymentStateTransition`
  (oba `extends \LogicException`, płasko w `Domain/Payment/`). Brak requestu przy dispatchu
  commanda to błąd integracji, nie warunek środowiskowy.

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

- `symfony/http-foundation: ^8.1` **jest już** w `Bridge/Symfony/composer.json` — brak zmiany
  zależności.
- `Request::getClientIp()` zamiast `getClientIps()[0]` — zwraca ten sam element (`[0]`), ale bez
  zakotwiczenia na indeksie tablicy.
- **Pułapka `trusted_proxies`:** Symfony honoruje `X-Forwarded-For`/`Forwarded` tylko gdy
  `framework.trusted_proxies` jest skonfigurowane. Bez tego `getClientIp()` zwraca `REMOTE_ADDR`,
  czyli **IP load-balancera**, a nie kupującego — cisza bez błędu. Wymaga dokumentacji w README
  Bridge, nie kodu.
- `SymfonyBridge` jest **pustą klasą** (brak `Extension`, brak `services.yaml` w Bridge) —
  rejestracja po stronie aplikacji użytkownika:

```yaml
# config/services.yaml użytkownika
PayWire\Core\Domain\Payment\CustomerIpResolver:
    alias: PayWire\Bridge\Symfony\Infrastructure\Http\SymfonyCustomerIpResolver
```

  Alias jawny, bo interfejs + jedna implementacja nie daje się rozstrzygnąć autowiringiem.
  Podmiana na własny resolver = nadpisanie tego aliasu.

### D13. `InitializePaymentFactory` — **odrzucone**

Rozważane: helper w Core z wstrzykniętym `CustomerIpResolver`, zwracający gotowy command.

**Odrzucone — nie dodaje wartości:**

1. **Pass-through.** Zero logiki, zero niezmienników ponad te, które już egzekwują
   `CustomerReference` i `CustomerIp`. Owija konstruktor w konstruktor.
2. **Zasłania kluczową właściwość D3.** Fabryka rozwiązująca IP *wewnątrz* `create()` sugeruje,
   że IP jest rozstrzygane „później" — dokładnie ten błąd mentalny, którego D3 ma zapobiec.
3. **Kontroler i tak ma `Request`.** `new CustomerIp($request->getClientIp())` to jedna linia;
   resolver jest potrzebny tylko dla wymogu „łatwe do dekorowania".
4. **Fail-fast już jest gwarantowany.** `CustomerReference` wymaga `CustomerIp` — zapomnienie to
   błąd typu, nie niespodzianka w runtime.
5. **YAGNI.** Gdy `InitializePayment` zyska kolejne wymagane pole, fabryka można dodać bez
   żadnej zmiany łamiącej.

**Zapisane, żeby nie wracało.** Jeśli kiedyś powstanie, to **w Bridge** (bo wie, jak rozstrzygnąć
IP), nie w Core.

### D4. Enumy dla `orderType` i `shipIndicator`

Wartości potwierdzone w KB (`payu-api-ref.yaml:7123-7139`):

- `OrderType`: `PURCHASE`, `ACC_FUNDING`, `LOAN`
- `ShipIndicator`: `BILLING_ADDRESS`, `VERIFIED_ADDRESS`, `OTHER_ADDRESS`, `SHIP_TO_STORE`,
  `DIGITAL_GOODS`, `TICKETS`, `NOT_SHIPPED`

Nadpisuje decyzję #9 poprzedniego speca („YAGNI — stringi") — realny use case się pojawił.

### D5. Reguły walidacji w `Browser` / `MerchantRiskIndicator` zostają

`Assert::greaterThan($screenWidth, 0)`, `Assert::range($colorDepth, 1, 48)` oraz
`preOrdered && null === preOrderedDate` → wyjątek. To **świadome reguły domenowe** (3DS/EMVCo),
nie założenia z OpenAPI — zapisane jako odstępstwo od zasady *„prefer passing the payload through"*
z uzasadnieniem.

### D6. `MerchantRiskIndicator` zawsze wysyła `preOrdered`/`reordered`

Nawet gdy `false`. PayU deklaruje je opcjonalne, jawne `false` jest akceptowalne — bez zmiany.

### D7. `RiskData` zostaje osobnym obiektem

Thin wrapper nad `Browser` — świadome odstępstwo od reguły *„VO tylko dla złożonych struktur"*;
zapewnia wymagalność pola `browser` na poziomie typu.

### D8. Kontrakt extension to `jsonSerialize()`, nie `payload()`

`payload()` wymuszałoby zmianę interfejsu bez zysku — `JsonSerializable` wystarcza.

### D9. `PayUGateway::submit()` w zakresie, ale może być zrobiony przez użytkownika

Etap oznaczony jako opcjonalny dla wykonawcy.

### D10. Reguły architektoniczne dla gateways i bridges

`phparkitect.php` pilnuje obecnie tylko Core. Dodajemy reguły dla `Gateway/*` i `Bridge/*`
(np. Domain gateways nie zależy od Bridge/Symfony; Bridge nie zależy od innych gatewayów).

### D11. Porządki w repo

- Usunąć zagnieżdżone katalogi `.git` w `Core`, `PayU`, `Bridge/Symfony` — to monorepo,
  workflow `mono-split.yaml` ogarnia podziały. (Root repo już trackuje te pliki; zagnieżdżone repo
  wprowadzają dwuznaczność — `git -C src/PayWire/Gateway/PayU status` pokazuje `?? src/`.)
- Dodać `vda-soft/paywire-core` do `require` w `src/PayWire/Gateway/PayU/composer.json` — kod
  importuje `PayWire\Core\...`, a bez deklaracji pakiet byłby niezainstalowalny po splitcie.

---

## Poza zakresem

- Refundy, capture, autoryzacja 3DS, webhooki PayU
- Cache'owanie tokena OAuth PayU
- Tworzenie mapowania ORM dla `Payment` (tylko zapis zależności — patrz D3)
- Zmiana `composer ci` (`csfixer` w trybie `fix`) — świadomie zostaje

---

## Etapy

### S0 — Korekta modelu extension (D1)
1. Usunąć `key()` z `OrderCreateRequestExtension`
2. `Settings::jsonSerialize()` owija w `['settings' => ...]`; usunąć `Settings::key()`
3. `ThreeDsExtension::jsonSerialize()` zwraca fragmenty na top-level; usunąć `key()`
4. `OrderCreateRequest::with()` — deduplikacja po `$extension::class`
5. Poprawić `ThreeDsExtensionTest`, `SettingsTest`

### S1 — Enumy (D4)
6. `Domain/Enum/OrderType.php`, `Domain/Enum/ShipIndicator.php`
7. Użycie w `MerchantRiskIndicator` + aktualizacja testów

### S2 — Testy przed refaktorem (D2, D3)
8. `OrderCreateRequestTest` — `jsonSerialize()` core-only, `with()` merge, override duplikatu
9. `CustomerIpTest` — IPv4, IPv6, `0.0.0.0` odrzuane, śmieci odrzucone
10. `SubmitPaymentHandlerTest` — pełny flow z mockowanym gateway

### S3 — Stage 4: extensions (D1)
11. `DescriptionsExtension`, `MCPDataExtension`, `PayMethodsExtension`, `ShoppingCartsExtension`,
    `CreditExtension`, `DonationExtension`, `SubmerchantExtension` + testy
12. Uwaga na kształt: `payMethods` → `['payMethods' => ['payMethod' => [...]]]`,
    `shoppingCarts` → `['shoppingCarts' => [...]]`

### S4 — Stage 5: refaktor `OrderCreateRequest` (D1, D2)
13. Usunąć 26 pól opcjonalnych, zostawić core + `with()`
14. `totalAmount`/`validityTime` → cast na string w `jsonSerialize()`
15. `deviceFingerprint` → `?string` (maxLength 255), `settings` → `?Settings`
16. `customerIp` → z `$payment->customer->ip` (VO w `CustomerReference`), nie z placeholder'a

### S5 — Stage 6: `customerIp` w Core + Bridge (D3, D12)
17. `CustomerIp` VO + `CustomerIpNotResolvable`
18. `CustomerIpResolver` interfejs w Core — kontrakt w D12
19. `CustomerReference::$ip` — trzeci parametr konstruktora + `jsonSerialize()`
20. `InitializePaymentHandler` — **bez zmian** (IP już płynie z commandem)
21. `SymfonyCustomerIpResolver` w `Bridge/.../Infrastructure/Http/` + test
22. `PayUGateway` — usunięcie placeholder'a `'127.0.0.1'` (linia 28), odczyt `$payment->customer->ip`
23. Aktualizacja 8 wywołań `new CustomerReference(...)` w testach
24. README Bridge: sekcja `CustomerIpResolver` + ostrzeżenie o `framework.trusted_proxies`

### S6 — Stage 7: `submit()` (D9)
25. Implementacja `PayUGateway::submit()` — opcjonalnie dla wykonawcy

### S7 — Architektura (D10)
26. Reguły `phparkitect` dla gateways i bridges

### S8 — Porządki (D11)
27. Usunąć zagnieżdżone `.git`
28. `vda-soft/paywire-core` w `PayU/composer.json`

---

## Wymagania testowe

- `OrderCreateRequestTest`: `jsonSerialize()` core-only, merge przez `with()`, override duplikatu
- `CustomerIpTest`: IPv4, IPv6, odrzucenie `0.0.0.0`, odrzucenie wartości niepoprawnej
- `CustomerReferenceTest`: **kontrakt serializacji** `{email, id, ip}` — bez zagnieżdżenia `{ip:{ip}}`
- `SubmitPaymentHandlerTest`: pełny flow z mockowanym gateway (D9/L3)
- Test per extension: kształt `jsonSerialize()`, pomijanie `null`
- `SymfonyCustomerIpResolverTest`: request z IP → VO; pusty `RequestStack` → `CustomerIpNotResolvable`
- **Bez** tautologicznych testów enumów (`->value` === literal)

---

## Ryzyka

| Ryzyko | Mitygacja |
|---|---|
| Refaktor `OrderCreateRequest` bez istniejącego testu | S2 przed S4 — test najpierw |
| Zmiana typu `totalAmount` na string może zmienić zachowanie | Dowód z KB (D2); weryfikacja w sandbox przy okazji S6 |
| `CustomerReference::__construct` — zmiana łamiąca publicznego kontraktu Core | Zaakceptowana w D3; aktualizacja 8 wywołań w S5 |
| `InitializePayment` jako wiadomość async — IP musi być w commandzie | Rozwiązane przez D3: `CustomerReference` jest częścią commanda |
| Brak mapowania ORM dla nowego pola | Zapisana zależność w D3; mapowanie poza zakresem |

---

## Progress log

- **2026-10-20** — Spec utworzony. Przejęte od `2026-10-14` (zamkniętego). Ustalenia: D1–D11.
  Implementacja **nie rozpoczęta**.
- **2026-10-20 (korekta D3)** — Użytkownik skorygował projekt `customerIp`:
  - IP trafia do **`CustomerReference`** (nie płasko na `Payment`) — `CustomerReference` jest
    obiektem domenowym trzymającym referencję do użytkownika, a nie danymi merchanta.
  - IP musi być **w commandzie**, bo `InitializePayment` może być dispatchowany asynchronicznie —
    resolver w handlerze straciłby `RequestStack`.
  - Konsekwencja uproszczenia: `InitializePayment` już nosi `CustomerReference`, więc
    `InitializePaymentHandler` i `Payment::initialize()` **nie wymagają żadnych zmian**; zmiana
    łamiąca ogranicza się do konstruktora `CustomerReference` (8 wywołań w testach).
  - Resolver zostaje w Bridge, ale wywoływany jest przy **budowaniu commanda** (kod użytkownika),
    nie w handlerze ani w gateway.
- **2026-10-20 (S0 krok 1 — GOTOWE)** — `key()` usunięty z `OrderCreateRequestExtension`,
  `Settings::key()` i `ThreeDsExtension::key()` usunięte. `Settings::jsonSerialize()` owija własne
  dane w `['settings' => ...]`; gdy wszystkie pola są `null` → `[]` (nie wysyła pustego obiektu).
  `ThreeDsExtension::jsonSerialize()` bez zmian — już zwracał fragmenty na top-level.
  Testy: `SettingsTest` (+nowy `testJsonSerializeWrapsOnlySetFields`), `ThreeDsExtensionTest`.
  Weryfikacja: phpunit 132/132, phpstan OK, cs-fixer clean.
  **Kolejność wykonawcza przeksekwoencjonowana** — `with()` (S0 pkt 4) przeniesione do kroku 6,
  bo `OrderCreateRequest` nie ma ani kolekcji extensions, ani `with()`.
- **2026-10-20 (D12, D13)** — Doprecyzowany kontrakt `CustomerIpResolver` z konkretnym kodem
  (Core: `CustomerIp`, `CustomerIpNotResolvable`, interfejs; Bridge:
  `SymfonyCustomerIpResolver` w `Infrastructure/Http/`). Zweryfikowane: `Assert::ip()` dostępny
  (`Assert.php:915`), `symfony/http-foundation` już w zależnościach Bridge, wyjątki Core idą
  płasko w `Domain/Payment/` jako `\LogicException`. `InitializePaymentFactory` **odrzucone**
  (D13) — pass-through bez wartości, zasłaniałby semantykę D3.



