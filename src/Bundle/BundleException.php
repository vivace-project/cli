<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Bundle;

/**
 * An invalid value, an invalid template or a target bundle:init does not write into.
 */
final class BundleException extends \RuntimeException
{
}
