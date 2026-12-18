<?php

declare(strict_types=1);

namespace Modules\Core\Application\Failures;

use RuntimeException;

/**
 * An action the user asked for that cannot be done (not allowed for them, or not in this state: e.g. a sale already
 * on a delivery note); the message is shown to the user as it is.
 */
final class ActionNotAllowed extends RuntimeException {}
