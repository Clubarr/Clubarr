<?php

namespace App\Commerce\Fulfilment;

use App\Commerce\Orders\OrderItem;

/** A registered, idempotent local delivery operation after verified settlement and capacity checks. */
interface FulfilmentHandler
{
    public function kind(): string;

    public function capable(): bool;

    /** Do not approve payments or change order/item status. Queue external work durably. */
    public function fulfil(OrderItem $item): void;
}
