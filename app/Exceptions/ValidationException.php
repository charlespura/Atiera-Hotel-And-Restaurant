<?php

namespace Atiera\Exceptions;

use RuntimeException;

/**
 * A service refused an action because of the input or a business rule (a date range, a status, a limit). The
 * message is written for the person using the page, so a controller shows it as it is (usually as a red flash
 * message). Database and programming errors are other exceptions and are not caught as this one.
 */
final class ValidationException extends RuntimeException
{
}
