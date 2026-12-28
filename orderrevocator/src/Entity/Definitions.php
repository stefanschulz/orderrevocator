<?php

/**
 * Copyright 2026 Stefan Schulz
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * @author    Stefan Schulz <schulz@the-loom.de>
 * @copyright 2026 Stefan Schulz
 * @license   http://www.apache.org/licenses/LICENSE-2.0 Apache License 2.0
 */
declare(strict_types=1);

namespace PrestaShop\Module\OrderRevocator\Entity;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Definitions
{
    public const MODULE_NAME = 'orderrevocator';
    public const TRANS_ADMIN = 'Modules.Orderrevocator.Orderrevocator';
    public const TRANS_SHOP = 'Modules.Orderrevocator.Shop';

    /** Minimum time a human needs between opening the form and submitting it. Blocks scripted instant submits. */
    public const RATE_LIMIT_MIN_FILL_SECONDS = 3;

    /** Time in which the same order reference and e-mail address count as a repeated submission. */
    public const RATE_LIMIT_COOLDOWN_SECONDS = 90;

    /** How many revocations are accepted within the window, per visitor address and per recipient. */
    public const RATE_LIMIT_MAX_PER_IP = 10;
    public const RATE_LIMIT_MAX_PER_EMAIL = 3;
    public const RATE_LIMIT_WINDOW_SECONDS = 3600;

    /** The hash of the visitor address is emptied after this time. */
    public const IP_HASH_LIFETIME_SECONDS = 86400;

    /** Input limits, enforced by the server and mirrored as maxlength in the form. */
    public const MAX_LENGTH_NAME = 255;
    public const MAX_LENGTH_EMAIL = 255;
    public const MAX_LENGTH_ORDER_REFERENCE = 64;
    public const MAX_LENGTH_MESSAGE = 5000;
}
