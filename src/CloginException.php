<?php

declare(strict_types=1);

namespace Yang1145\Clogin;

use RuntimeException;

/**
 * A login failure that is safe to show to the visitor.
 *
 * The error key maps to a translation under
 * `yang1145-clogin-oauth.forum.errors.*`; the optional detail is only shown
 * when the aggregator returned a message we want to pass through.
 */
final class CloginException extends RuntimeException
{
    public function __construct(
        public readonly string $errorKey,
        public readonly ?string $detail = null
    ) {
        parent::__construct($errorKey);
    }
}
