{*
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
 *}
<div class="col-md-2 links wrapper orderrevocator-footer">
    {* Never hide this link behind a toggle: the revocation function has to be visible at all times. *}
    <p class="h3">{l s='Legal' d='Modules.Orderrevocator.Shop'}</p>

    <a class="btn btn-primary btn-orderrevocator" href="{$revocation_url|escape:'html':'UTF-8'}" title="{l s='Revoke order' d='Modules.Orderrevocator.Shop'}" rel="nofollow">
        <i class="material-icons font-size-16" style="vertical-align: middle; margin-right: 5px;">history</i>
        {l s='Revoke order' d='Modules.Orderrevocator.Shop'}
    </a>
</div>
