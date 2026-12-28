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
{extends file='page.tpl'}

{block name='page_title'}
    {l s='Revoke order' d='Modules.Orderrevocator.Shop'}
{/block}

{block name='page_content'}
    {* no ID here: page.tpl of the theme already provides id="content" *}
    <div class="page-content card card-block">

        {capture name='orderrevocator_contact'}
            <p class="orderrevocator-contact">
                {l s='Contact us:' d='Modules.Orderrevocator.Shop'}
                <a href="mailto:{$contact_email|escape:'html':'UTF-8'}">{$contact_email|escape:'html':'UTF-8'}</a>
                &middot;
                <a href="{$contact_url|escape:'html':'UTF-8'}">{l s='Contact form' d='Modules.Orderrevocator.Shop'}</a>
            </p>
        {/capture}

        {if $unconfirmed_since}
            <div class="alert alert-warning orderrevocator-unconfirmed" role="alert">
                <h3>{l s='Cancellation received' d='Modules.Orderrevocator.Shop'}</h3>
                <p>{l s='Your cancellation has been received, but we could not deliver the confirmation e-mail.' d='Modules.Orderrevocator.Shop'}</p>
                <p>{l s='Time of receipt:' d='Modules.Orderrevocator.Shop'} <strong>{$unconfirmed_since|escape:'html':'UTF-8'}</strong></p>
                <p>{l s='Please note this time or take a screenshot of this page.' d='Modules.Orderrevocator.Shop'}</p>
                {$smarty.capture.orderrevocator_contact nofilter}
            </div>
        {elseif $success}
            <div class="alert alert-success" role="alert">
                <h3>{l s='Cancellation successfully submitted' d='Modules.Orderrevocator.Shop'}</h3>
                <p>{l s='Your cancellation has been received. We have sent a confirmation with all details and the exact time of receipt.' d='Modules.Orderrevocator.Shop'}</p>
            </div>
        {else}
            {if $offer_contact}
                <div class="alert alert-info">{$smarty.capture.orderrevocator_contact nofilter}</div>
            {/if}

            <p>{l s='You can use this form to quickly and easily revoke your order.' d='Modules.Orderrevocator.Shop'}</p>
            <form action="{$action_url}" method="post">
                {* CSRF Security Token *}
                <input type="hidden" name="token" value="{$token}">
                <input type="hidden" name="rendered_at" value="{$rendered_at|escape:'html':'UTF-8'}">

                {* Honeypot Bot Protection *}
                <div style="display:none !important;">
                    <label for="website_hp" class="col-md-3 form-control-label required">Website HP</label>
                    <input type="text" name="website_hp" id="website_hp" value="" autocomplete="off"/>
                </div>

                {* Customer Name Input *}
                <div class="form-group row">
                    <label for="customer_name"
                           class="col-md-3 form-control-label required">{l s='Your name' d='Modules.Orderrevocator.Shop'}</label>
                    <div class="col-md-6">
                        <input type="text" class="form-control" name="customer_name" id="customer_name" required
                               maxlength="{$max_length.customer_name}" value="{$form_values.customer_name|escape:'html':'UTF-8'}">
                    </div>
                </div>

                {* Order Reference Input *}
                <div class="form-group row">
                    <label for="order_reference"
                           class="col-md-3 form-control-label required">{l s='Order reference' d='Modules.Orderrevocator.Shop'}</label>
                    <div class="col-md-6">
                        <input class="form-control" name="order_reference" id="order_reference" type="text" required
                               maxlength="{$max_length.order_reference}" value="{$form_values.order_reference|escape:'html':'UTF-8'}">
                        <small class="form-text text-muted">{l s='You can find the order number in your order confirmation.' d='Modules.Orderrevocator.Shop'}</small>
                    </div>
                </div>

                {* Customer Email Input *}
                <div class="form-group row">
                    <label for="customer_email"
                           class="col-md-3 form-control-label required">{l s='Email address' d='Modules.Orderrevocator.Shop'}</label>
                    <div class="col-md-6">
                        <input class="form-control" name="customer_email" id="customer_email" type="email" required
                               maxlength="{$max_length.customer_email}" value="{$form_values.customer_email|escape:'html':'UTF-8'}">
                    </div>
                </div>

                {* Message Input (Optional) *}
                <div class="form-group row">
                    <label for="message"
                           class="col-md-3 form-control-label">{l s='Additional details / Reason (Optional)' d='Modules.Orderrevocator.Shop'}</label>
                    <div class="col-md-6">
                    <textarea class="form-control" name="message" id="message"
                              rows="4" maxlength="{$max_length.message}">{$form_values.message|escape:'html':'UTF-8'}</textarea>
                    </div>
                </div>

                <footer class="form-footer text-sm-center">
                    <button class="btn btn-primary" name="submit_revocation" type="submit">
                        {l s='Confirm cancellation' d='Modules.Orderrevocator.Shop'}
                    </button>
                </footer>
            </form>
        {/if}
    </div>
{/block}