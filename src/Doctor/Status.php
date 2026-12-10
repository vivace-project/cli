<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\Cli\Doctor;

enum Status: string
{
    case Pass = 'ok';
    case Warning = 'warning';
    case Failure = 'failure';
}
