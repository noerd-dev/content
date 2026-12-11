<?php

declare(strict_types=1);

namespace Noerd\Content\Exceptions;

use RuntimeException;

/**
 * The translator cannot work for now (a used-up budget, a missing key): the
 * job fails without retrying, `content:translate` picks the texts up later.
 * Its message is shown to the people who edit the content — an English
 * translation key; what the provider said belongs into `previous`.
 */
final class TranslationUnavailableException extends RuntimeException {}
