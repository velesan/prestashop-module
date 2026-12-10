{*
 * 2007-2026 PrestaShop.
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2007-2026 PrestaShop SA
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * International Registered Trademark & Property of PrestaShop SA
 *}
<div class="gk-pickup-widget"{if $gk_hidden_mode} style="display:none;"{/if}
     data-gk-carrier-name="{$gk_carrier_name|escape:'html':'UTF-8'}"
     data-gk-service-code="{$gk_service_code|escape:'html':'UTF-8'}"
     data-gk-carrier-type="{$gk_carrier_type|escape:'html':'UTF-8'}"
     data-gk-carrier-id="{$gk_carrier_id|intval}"
     data-gk-is-cod="{$gk_is_cod|escape:'html':'UTF-8'}"
     data-gk-cart-id="{$cart_id|escape:'html':'UTF-8'}"
     data-gk-token="{$gk_token|escape:'html':'UTF-8'}"
     data-gk-rest-endpoint="{$rest_endpoint|escape:'html':'UTF-8'}"
     data-gk-delivery-city="{$city|escape:'html':'UTF-8'}"
     data-gk-delivery-postcode="{$postcode|escape:'html':'UTF-8'}"
     data-gk-delivery-country-iso="{$country_iso|escape:'html':'UTF-8'}"
     data-gk-saved-type="{if $saved_pickup_type}{$saved_pickup_type|escape:'html':'UTF-8'}{/if}"
     data-gk-saved-code="{if $saved_pickup_code}{$saved_pickup_code|escape:'html':'UTF-8'}{/if}">

    <div class="gk-pickup-error-banner">
        {l s='Select a pickup point before continuing' mod='globkuriermodule'}
    </div>

    <p class="gk-pickup-heading">{l s='Pickup points nearest to your delivery address' mod='globkuriermodule'}</p>

    <div class="gk-pickup-loader" style="display:none;"><div class="lds-ripple"><div></div><div></div></div></div>

    <ul class="gk-pickup-list" role="radiogroup" aria-label="{l s='Pickup points' mod='globkuriermodule'}"></ul>

    <p class="gk-pickup-empty" style="display:none;">
        {l s='No pickup points found nearby. Search by town, street or point code.' mod='globkuriermodule'}
    </p>

    <div class="gk-pickup-search">
        <div class="input-group">
            <input type="text" name="pickup_town" class="form-control pickup_town" autocomplete="off"
                   placeholder="{l s='Post code, town, street or point code' mod='globkuriermodule'}"
                   aria-label="{l s='Post code, town, street or point code' mod='globkuriermodule'}" />
            <span class="input-group-btn">
                <button type="button" class="btn btn-primary search-button">{l s='Search' mod='globkuriermodule'}</button>
            </span>
        </div>
    </div>

    <button type="button" class="btn btn-link gk-pickup-more">{l s='Show more on the map' mod='globkuriermodule'}</button>

    <div class="gk-map-container" style="display:none;"></div>

    {* Value holder: keeps the pickup check (delivery step submit, One Page Checkout form validity) in one place *}
    <select name="pickup_point" class="gk-pickup-value" style="display:none;" aria-hidden="true" tabindex="-1">
        <option value="0"></option>
    </select>
</div>

<script type="text/javascript">
(function () {
    'use strict';

    window.GlobKurier = window.GlobKurier || {};

    // Initialized once; every widget render writes the same data
    window.GlobKurier.config = {
        cart: {
            id: {$cart_id|intval},
            token: '{$gk_token|escape:'javascript':'UTF-8'}'
        },
        api: {
            endpoint: '{$rest_endpoint|escape:'javascript':'UTF-8'}'
        },
        address: {
            city: '{$city|escape:'javascript':'UTF-8'}',
            postcode: '{$postcode|escape:'javascript':'UTF-8'}',
            countryIso: '{$country_iso|escape:'javascript':'UTF-8'}'
        },
        i18n: {
            select: '{l s='Select' mod='globkuriermodule' js=1}',
            selected: '{l s='Selected' mod='globkuriermodule' js=1}',
            searchMin: '{l s='Type at least 3 characters' mod='globkuriermodule' js=1}',
            noResults: '{l s='No pickup points found for:' mod='globkuriermodule' js=1}',
            error: '{l s='Pickup points could not be loaded. Try again.' mod='globkuriermodule' js=1}',
            saveError: '{l s='The pickup point could not be saved. Try again.' mod='globkuriermodule' js=1}',
            mapError: '{l s='The map could not be loaded.' mod='globkuriermodule' js=1}',
            hideMap: '{l s='Hide the map' mod='globkuriermodule' js=1}',
            showMap: '{l s='Show more on the map' mod='globkuriermodule' js=1}',
            openingHours: '{l s='Opening hours' mod='globkuriermodule' js=1}'
        }
    };
})();
</script>
