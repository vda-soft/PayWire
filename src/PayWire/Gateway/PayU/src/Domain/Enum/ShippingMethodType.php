<?php

declare(strict_types=1);

namespace PayWire\Gateway\PayU\Domain\Enum;

enum ShippingMethodType: string
{
    case Courier = 'COURIER';
    case CollectionPointPickup = 'COLLECTION_POINT_PICKUP';
    case ParcelLocker = 'PARCEL_LOCKER';
    case StorePickup = 'STORE_PICKUP';
}
