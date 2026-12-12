<?php

namespace App\Commerce\Gateways;

use RuntimeException;

/** A webhook that failed verification. Nothing is stored for it (§6.2). */
final class InvalidWebhook extends RuntimeException {}
