<?php

namespace App\Exceptions;

use RuntimeException;

/** A sale/return/transfer rule was broken; the message is shown to the person as-is. */
class SaleRuleViolation extends RuntimeException {}
