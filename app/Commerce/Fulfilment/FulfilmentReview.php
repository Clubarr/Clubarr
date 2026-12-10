<?php

namespace App\Commerce\Fulfilment;

use InvalidArgumentException;

/** A safe, non-personal reason code for an item requiring operator review. */
final class FulfilmentReview extends InvalidArgumentException
{
}
