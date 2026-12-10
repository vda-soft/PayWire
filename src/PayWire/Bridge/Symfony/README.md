# PayWire Symfony bridge

Provides a PayWire integration for Symfony applications.

See main README.md file for instructions.

## Customer IP resolution

`PayWire\Core\Domain\Payment\CustomerIpResolver` is a Core interface that resolves the customer's IP address from the current HTTP request. Bridges provides implementation of it for you.

### Service registration

The bridge registers an alias automatically:

```yaml
# config/packages/paywire.yaml
PayWire\Core\Domain\Payment\CustomerIpResolver:
    alias: PayWire\Bridge\Symfony\Infrastructure\Http\SymfonyCustomerIpResolver
```

Import this in your application or prepare your own implementation.

### Usage

Inject `CustomerIpResolver` into your controller or command handler and call `resolve()` when building the `InitializePayment` command:

```php
use PayWire\Core\Application\Command\InitializePayment;
use PayWire\Core\Domain\Payment\CustomerIpResolver;
use PayWire\Core\Domain\Payment\CustomerReference;
use Symfony\Component\Messenger\MessageBusInterface;

final class PaymentController
{
    public function __construct(
        private CustomerIpResolver $ipResolver,
        private MessageBusInterface $bus,
    ) {
    }

    public function initialize(string $email, string $customerId): void
    {
        $ip = $this->ipResolver->resolve(); // CustomerIp value object

        $command = new InitializePayment(
            gateway: GatewayEnum::PayU,
            total: Money::of('12.34', 'USD'),
            description: 'Payment',
            order: new OrderReference('order', 'order-123'),
            customer: new CustomerReference($email, $customerId, $ip),
            posId: 'pos-123',
        );

        $this->bus->dispatch($command);
        //or
        //$this->paymentProcessor->prepareAndSubmit($command);
    }
}
```

> **Warning:** `SymfonyCustomerIpResolver` relies on `RequestStack::getCurrentRequest()->getClientIp()`. Make sure your Symfony `trusted_proxies` are configured correctly (`framework.trusted_proxies`) so that `getClientIp()` returns the real client IP and not a proxy IP. If your app sits behind a reverse proxy, list its IP(s) in `trusted_proxies`.
