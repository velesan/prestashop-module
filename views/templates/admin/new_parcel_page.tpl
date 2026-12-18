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
{if empty($config->defaultCountryCode) || !isset($config->defaultCountryCode)}
<div class="alert alert-danger">
    <p>{l s='Complete all data in the module configuration.' mod='globkuriermodule'}</p>
</div>
{else}

<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<style type="text/css">
    [ng\:cloak], [ng-cloak], .ng-cloak {
        display: none !important;
    }
    .gk-field-error {
        border-color: #e74c3c !important;
        box-shadow: 0 0 4px rgba(231, 76, 60, 0.4) !important;
    }
</style>

<div class="panel" id="gk-parcel-app">
    <div class="panel-heading">
        <i class="icon-cogs"></i> {l s='Ship parcel with Globkurier' mod='globkuriermodule'}
        {if $orderId}{l s='Based on order' mod='globkuriermodule'} #{$orderId|escape:'htmlall':'UTF-8'}{/if}
        {if $gkApiEnvIsTest}
        <span class="label label-warning" style="margin-left:8px; vertical-align:middle;" title="{l s='GlobKurier API environment is set to Test. Switch to Production in module settings before shipping real parcels.' mod='globkuriermodule'}">
            {l s='TEST MODE' mod='globkuriermodule'}
        </span>
        {/if}
    </div>

    <div class="alert alert-danger" id="validationErrors" style="display:none; margin:10px 20px 0;">
        <strong>{l s='Please correct the following before continuing' mod='globkuriermodule'}</strong>
        <ul id="validationErrorsList" style="margin-bottom:0;"></ul>
    </div>

    <div class="bootstrap" id="orderErrorBox" style="display:none;">
        <div class="alert alert-danger">
            <h4>{l s='We\'ve try to send you request but there was an error' mod='globkuriermodule'}</h4>
            <ul id="orderErrorList"></ul>
            <button type="button" class="close" id="orderErrorClose">×</button>
        </div>
    </div>

    <div class="bootstrap" id="validationErrorBox" style="display:none;">
        <div class="alert alert-danger">
            <h4>{l s='There is some validation errors. Please fix them before you can continue' mod='globkuriermodule'}</h4>
            <span id="valErrSenderPhone" style="display:none;">{l s='Please provide sender phone number' mod='globkuriermodule'}</span>
            <span id="valErrReceiverPhone" style="display:none;">{l s='Please provide receiver phone number' mod='globkuriermodule'}</span>
            <span id="valErrNoPickupMethod" style="display:none;">{l s='Please select a courier pickup method' mod='globkuriermodule'}</span>
            <span id="valErrCodSwiftRequired" style="display:none;">{l s='SWIFT/BIC code is required for a non-Polish COD account' mod='globkuriermodule'}</span>
            <button type="button" class="close" id="validationErrorClose">×</button>
        </div>
    </div>

    <div class="panel-body" id="processingBox" style="display:none;">
        <div class="page-loader" style="text-align: center; font-size: 25px!important; color: #ccc;">
            <i class="icon-cog icon-spin"></i>
        </div>
    </div>
    <div class="panel-body order-placed" id="orderPlacedBox" style="display:none;">
        <div class="col-lg-12" style="text-align: center;">
            <h2><i class="icon-check" style="font-size: 50px!important; color:#96c21f;"></i></h2>
            <h2>Zamówienie zostało złożone pomyślnie</h2>
            <p>{l s='Parcel No' mod='globkuriermodule'}: <span id="orderPlacedNumber"></span></p>
            <p id="orderPlacedTrackingRow" style="display:none;">
                <span id="orderPlacedTrackingLabel" style="display:none;">{l s='Tracking No' mod='globkuriermodule'}: <strong><span id="orderPlacedTracking"></span></strong></span>
                <span id="orderPlacedTrackingSpinner" style="display:none;"><i class="icon-cog icon-spin"></i> Oczekiwanie na kod śledzenia...</span>
                <span id="orderPlacedTrackingTimeout" style="display:none; color:#c0392b;">Nie udało się pobrać kodu śledzenia. Sprawdź panel GlobKurier.</span>
            </p>
            <button class="btn btn-warning" onclick="location.reload();">{l s='Ship next' mod='globkuriermodule'}</button>
            <button class="btn btn-primary" id="downloadLabelBtn" style="display:none; margin-left:8px;">Pobierz etykietę</button>
            <div class="alert alert-danger" id="downloadLabelError" style="display:none; margin:10px auto 0; max-width:600px;"></div>
        </div>
        {* Customs documents for the shipment just placed - mounted by showOrderPlaced() only for customs shipments *}
        <div class="col-lg-12">
            <div class="gk-td-panel" id="orderPlacedTradeDocs" style="display:none; margin:20px auto 0; max-width:960px;"></div>
        </div>
    </div>
    <div class="panel-body" id="mainFormBox">
        <div class="col-lg-4">
            <div class="row">
                <div class="col-lg-6" id="senderBox">
                    <div class="panel">
                        <div class="panel-heading">{l s='Sender' mod='globkuriermodule'} <button class="btn btn-primary btn-gk-primary btn-xs pull-right" href="#" id="senderChangeLink">{l s='change' mod='globkuriermodule'}</button></div>
                        <div class="panel-body">
                            <div id="senderDisplay">
                                <div><strong id="sender_display_name"></strong></div>
                                <div><span id="sender_display_street"></span> / <span id="sender_display_houseNumber"></span></div>
                                <div><span id="sender_display_postalCode"></span> <span id="sender_display_city"></span></div>
                                <div>(<span id="sender_display_countryIso"></span>)</div>
                                <br/>
                                <div><a href="#">{l s='Contact person' mod='globkuriermodule'}</a></div>
                                <div id="sender_display_contact"></div>
                                <div id="sender_display_phone"></div>
                                <div id="sender_display_email"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6 receiverAddressBox" id="receiverBox">
                    <div class="panel">
                        <div class="panel-heading">{l s='Receiver' mod='globkuriermodule'} <button class="btn btn-primary btn-gk-primary btn-xs pull-right" href="#" id="receiverChangeLink">{l s='change' mod='globkuriermodule'}</button></div>
                        <div class="panel-body">
                            <div id="receiverDisplay">
                                <div><strong id="receiver_display_name"></strong></div>
                                <div><span id="receiver_display_street"></span> / <span id="receiver_display_houseNumber"></span></div>
                                <div><span id="receiver_display_postalCode"></span> <span id="receiver_display_city"></span></div>
                                <div>(<span id="receiver_display_countryIso"></span>)</div>
                                <br/>
                                <div><a href="#">{l s='Contact person' mod='globkuriermodule'}</a></div>
                                <div id="receiver_display_contact"></div>
                                <div id="receiver_display_phone"></div>
                                <div id="receiver_display_email"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="row" id="terminalInfo" style="margin-top: 10px;" data-service="{$service|escape:'htmlall':'UTF-8'}">
                <div class="col-lg-12">
                    <div class="panel" style="border: 3px dashed #79a600;">
                        <div class="panel-body">
                            {l s='Your customer has chosen to have the parcel delivered by a courier' mod='globkuriermodule'} <strong>{if $presta_carrier_name}{$presta_carrier_name|escape:'htmlall':'UTF-8'}{/if}</strong>
                            {if isset($terminalCode) && $terminalCode}{l s='with pickup point' mod='globkuriermodule'}[<strong id="terminalCode"></strong>]{/if}

                            <br/><br/>
                            {l s='If the client selected a carrier mapped in the module configuration, only services matched to the selected carrier will be considered in the quote.' mod='globkuriermodule'}
                            {l s='If you want to get all services anyway, please click button below' mod='globkuriermodule'}

                            <div class="form-group">
                                <label class="col-lg-4 control-label" style="margin-bottom: 0;
                                    padding-top: 7px; text-align: right; width: 34%;">
                                    {l s='Show all carriers' mod='globkuriermodule'}</label>
                                <div class="col-lg-4">
                                    <span class="switch prestashop-switch prestashop-switch-gk fixed-width-lg">
                                        <input name="service_filters" id="service_filters_on" value="1" type="radio">
                                        <label for="service_filters_on" class="radioCheck" id="disableServiceFilters">
                                            <i class="color_success"></i> {l s='Yes' mod='globkuriermodule'}
                                        </label>
                                        <input name="service_filters" id="service_filters_off" value="0" checked="checked" type="radio">
                                        <label for="service_filters_off" class="radioCheck" id="enableServiceFilters">
                                            <i class="color_danger"></i> {l s='No' mod='globkuriermodule'}
                                        </label>
                                        <a class="slide-button btn"></a>
                                    </span>
                                </div>
                            </div>
                            <p class="help-block" id="gkCarrierSwitchNote" style="display:none; clear:both;">{l s='None of the offers comes from the carrier chosen by the customer - all carriers are shown.' mod='globkuriermodule'}</p>
                        </div>
                    </div>
                </div>
            </div>
            {* Sender's dangerous goods statement, as in GK's own order form - sent as containsDangerousGoods: false (buildOrderData()) *}
            <div class="row">
                <div class="col-lg-12">
                    <div class="panel gk-dg-declaration" id="gkDgDeclaration" role="group" aria-labelledby="gkDgTitle">
                        <div class="panel-heading" id="gkDgTitle">{l s='Sender declaration' mod='globkuriermodule'} <span class="gk-dg-required" aria-hidden="true">*</span></div>
                        <div class="panel-body">
                            <div class="gk-dg-statement">
                                <p class="gk-dg-text collapsed" id="gkDgText">{l s='I declare, under legal and criminal liability, that the contents of the shipment match the description and the declared value, and that the shipment contains no dangerous goods (including lithium batteries, also inside devices), tobacco products, e-cigarettes or any other items excluded from carriage. A false declaration risks an aviation disaster, as well as the shipment being withheld, the account being blocked, costs being charged and the matter being reported to the competent authorities.' mod='globkuriermodule'}</p>
                                <button type="button" class="btn btn-link gk-dg-toggle" id="gkDgToggle" aria-controls="gkDgText" aria-expanded="false" data-more="{l s='read more' mod='globkuriermodule'}" data-less="{l s='show less' mod='globkuriermodule'}">{l s='read more' mod='globkuriermodule'}</button>
                            </div>
                            <div class="gk-dg-switch" role="radiogroup" aria-labelledby="gkDgSwitchLabel" aria-required="true" aria-describedby="gkDgText gkDgError">
                                <span class="gk-dg-switch-label" id="gkDgSwitchLabel">{l s='I confirm the declaration' mod='globkuriermodule'}</span>
                                <span class="switch prestashop-switch prestashop-switch-gk fixed-width-lg">
                                    <input name="gk_dg_confirmed" id="gkDgConfirmed_on" value="1" type="radio">
                                    <label for="gkDgConfirmed_on" class="radioCheck">
                                        <i class="color_success"></i> {l s='Yes' mod='globkuriermodule'}
                                    </label>
                                    <input name="gk_dg_confirmed" id="gkDgConfirmed_off" value="0" checked="checked" type="radio">
                                    <label for="gkDgConfirmed_off" class="radioCheck">
                                        <i class="color_danger"></i> {l s='No' mod='globkuriermodule'}
                                    </label>
                                    <a class="slide-button btn"></a>
                                </span>
                            </div>
                            <p class="gk-dg-error" id="gkDgError" role="alert" aria-live="polite" style="display:none;">{l s='Confirm the sender declaration to place the shipment.' mod='globkuriermodule'}</p>
                            <p class="help-block gk-dg-adr-note">{l s='Shipments with dangerous goods (ADR) can be sent in the GlobKurier panel.' mod='globkuriermodule'} <a href="https://www.globkurier.pl/" target="_blank" rel="noopener noreferrer">{l s='Go to GlobKurier' mod='globkuriermodule'}</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {* Wide (col-lg-8) while the offers are being browsed, narrow (col-lg-4) once one is picked - toggled by setOfferLayout() *}
        <div class="col-lg-8 gk-service-column" id="gkServiceColumn">
            <div class="col-lg-12" id="servicesContainer" data-initial-product-symbol="{$config->defaultServiceCode|escape:'htmlall':'UTF-8'}">
                <div class="panel">
                    <div class="panel-heading">
                        {l s='Choose delivery' mod='globkuriermodule'}
                    </div>
                    <div class="panel-body">
                        {* Shipment template: fills the parcel dimensions/weight/content (applyTemplate()) and re-quotes the offers *}
                        {if $gk_all_templates_json && $gk_all_templates_json != '[]'}
                        <div class="gk-template-picker">
                            <label for="gk-template-select">{l s='Template' mod='globkuriermodule'}</label>
                            <select class="form-control" id="gk-template-select">
                                <option value="">{l s='-- no template --' mod='globkuriermodule'}</option>
                            </select>
                        </div>
                        {/if}
                        <div id="chosenServiceBlock" style="display:none;">
                            <div class="gk-chosen-service">
                                <img id="chosenServiceLogo" class="gk-chosen-service-logo" src="" alt="" style="display:none;">
                                <div class="gk-chosen-service-text"><strong id="chosenServiceCarrier"></strong><br/><span id="chosenServiceName"></span></div>
                            </div>
                            <div id="chosenServiceSummary" style="margin-top: 10px;"></div>
                            <hr/>
                        </div>

                        {* Shipment parameters as static data once quoted, with "Change details" reopening the form *}
                        <section id="gkShipmentSummary" class="gk-shipment-summary" style="display:none;" aria-label="{l s='Shipment parameters' mod='globkuriermodule'}">
                            <dl class="gk-shipment-summary-list">
                                <div class="gk-shipment-summary-item">
                                    <dt>{l s='Shipment' mod='globkuriermodule'}</dt>
                                    <dd id="gkSummaryParcel"></dd>
                                </div>
                                <div class="gk-shipment-summary-item">
                                    <dt>{l s='Route' mod='globkuriermodule'}</dt>
                                    <dd id="gkSummaryRoute"></dd>
                                </div>
                                <div class="gk-shipment-summary-item" id="gkSummaryCountItem">
                                    <dt>{l s='Showing' mod='globkuriermodule'}</dt>
                                    <dd id="gkSummaryCount"></dd>
                                </div>
                            </dl>
                            <button type="button" class="gk-shipment-summary-edit" id="gkEditShipmentBtn" aria-controls="gkShipmentForm" aria-expanded="false">{l s='Change details' mod='globkuriermodule'}</button>
                        </section>

                        <div id="gkShipmentForm" class="gk-shipment-form">
                            <div class="row">
                                <div class="col-xs-12 col-sm-4">
                                    <div class="form-group"><label for="pkg-length">{l s='Length (cm)' mod='globkuriermodule'}</label><input id="pkg-length" type="number" step="1" min="1" class="form-control"></div>
                                </div>
                                <div class="col-xs-12 col-sm-4">
                                    <div class="form-group"><label for="pkg-width">{l s='Width (cm)' mod='globkuriermodule'}</label><input id="pkg-width" type="number" step="1" min="1" class="form-control"></div>
                                </div>
                                <div class="col-xs-12 col-sm-4">
                                    <div class="form-group"><label for="pkg-height">{l s='Height (cm)' mod='globkuriermodule'}</label><input id="pkg-height" type="number" step="1" min="1" class="form-control"></div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-xs-6">
                                    <div class="form-group"><label for="pkg-weight">{l s='Weight (kg)' mod='globkuriermodule'}</label><input id="pkg-weight" type="number" step="0.01" min="0.01" class="form-control"></div>
                                </div>
                                <div class="col-xs-6">
                                    <div class="form-group"><label for="pkg-count">{l s='Quantity' mod='globkuriermodule'}</label><input id="pkg-count" type="number" step="1" min="1" class="form-control" value="1"></div>
                                </div>
                            </div>
                            {if isset($order_products_weight) && ($order_products_weight > 0 || (isset($catalog_products_weight) && $catalog_products_weight > 0))}
                            <div class="row">
                                <div class="col-lg-12">
                                    {if $order_products_weight > 0}
                                    <p class="text-muted" style="font-size:12px; margin-bottom:6px;">{l s='Total product weight from order' mod='globkuriermodule'}: <strong>{$order_products_weight|floatval} kg</strong></p>
                                    {else}
                                    <p class="text-muted" style="font-size:12px; margin-bottom:6px;">{l s='Total product weight from order' mod='globkuriermodule'}: <strong>0 kg</strong> &nbsp;·&nbsp; {l s='Sum of product weights from catalog' mod='globkuriermodule'}: <strong>{$catalog_products_weight|floatval} kg</strong></p>
                                    {/if}
                                </div>
                            </div>
                            {/if}
                            <div id="carrierLimitsWarning" class="alert alert-warning" style="display:none; margin-bottom: 10px;">
                                {l s='Some values exceed the maximum limits of the carrier.' mod='globkuriermodule'}
                            </div>
                            <div class="gk-shipment-form-actions">
                                <button type="button" id="getServicesBtn" class="btn btn-primary btn-gk-primary">
                                    {l s='Get services' mod='globkuriermodule'}
                                    <i class="icon-cog icon-spin" style="display:none; margin-left:6px;"></i>
                                </button>
                                <button type="button" id="gkCancelShipmentEditBtn" class="btn btn-default" style="display:none;">{l s='Cancel' mod='globkuriermodule'}</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {* Offers from GET /products, listed here until one is picked (rendered by renderOffers()) *}
            <div class="col-lg-12" id="gkOffersContainer" style="display:none;">
                <div id="gkOffers" class="gk-offers"></div>
            </div>
            <div class="col-lg-12" id="servicesListContainer" style="display:none;">
                <div class="panel">
                    <div class="panel-heading">{l s='Shipping' mod='globkuriermodule'}</div>
                    <div class="panel-body form-horizontal" id="serviceOptionsBody" style="margin-left:20px;">
                        <div class="form-group deliverySending">
                            <label class="radio"><input type="radio" name="pickup_type" id="pickup" value="PICKUP" {if !($selected_template && $selected_template.collection_type == 'POINT')}checked{/if}> {l s='The parcel will be picked up by a courier' mod='globkuriermodule'}</label>
                            <label class="radio"><input type="radio" name="pickup_type" id="point" value="POINT" {if $selected_template && $selected_template.collection_type == 'POINT'}checked{/if}> {l s='I will send the shipment at the terminal' mod='globkuriermodule'}</label>
                        </div>
                        <div id="pickupMethodAddons" style="display:none; margin-top:4px;"></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-12" id="serviceOptionsContainer" style="display:none;">
                <div class="panel">
                    <div class="panel-heading">{l s='Service options' mod='globkuriermodule'}</div>
                    <div class="panel-body additionalInfo" id="serviceOptionsBody">
                        <div class="form-group row receiverAddressPointId receiverAddressPointIdinpost" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='InPost' mod='globkuriermodule'}<br/>{l s='pickup point' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><div class="well" style="padding:6px;">
                                <span id="inpostReceiverLabel"></span>
                                <button class="btn btn-primary btn-gk-primary btn-xs open-terminal-picker" data-target="inPostReceiverPoint">{l s='Choose/Change' mod='globkuriermodule'}</button>
                            </div></div>
                        </div>
                        <div class="row" id="pickupMeta" style="margin-bottom:10px;">
                            <div class="col-lg-6"><label>{l s='Date sending' mod='globkuriermodule'}</label><input type="text" id="sendDateInput" class="form-control" placeholder="YYYY-MM-DD"></div>
                            <div class="col-lg-6"><label>{l s='Pickup time' mod='globkuriermodule'}</label><select id="pickupTimeSelect" class="form-control"><option value="">-- {l s='select' mod='globkuriermodule'} --</option></select></div>
                        </div>
                        <div class="form-group row senderAddressPointId senderAddressPointIdUnified" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='Sending point' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><div class="well" style="padding:6px;">
                                <span id="senderPointLabel"></span>
                                <button class="btn btn-primary btn-gk-primary btn-xs open-terminal-picker" data-role="sender">{l s='Choose/Change' mod='globkuriermodule'}</button>
                            </div></div>
                        </div>
                        <div class="form-group row receiverAddressPointId receiverAddressPointIdorlen" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='ORLEN Paczka' mod='globkuriermodule'}<br/>{l s='pickup point' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><div class="well" style="padding:6px;">
                                <span id="orlenReceiverLabel"></span>
                                <button class="btn btn-primary btn-gk-primary btn-xs open-terminal-picker" data-target="paczkaRuchReceiverPoint">{l s='Choose/Change' mod='globkuriermodule'}</button>
                            </div></div>
                        </div>
                        <div class="form-group row receiverAddressPointId receiverAddressPointIdpocztex48" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='Pocztex48 OWP' mod='globkuriermodule'}<br/>{l s='pickup point' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><div class="well" style="padding:6px;">
                                <span id="pocztexReceiverLabel"></span>
                                <button class="btn btn-primary btn-gk-primary btn-xs open-terminal-picker" data-target="pocztex48owpReceiverPoint">{l s='Choose/Change' mod='globkuriermodule'}</button>
                            </div></div>
                        </div>
                        <div class="form-group row receiverAddressPointId receiverAddressPointIddhl" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='DHL ParcelShop' mod='globkuriermodule'}<br/>{l s='pickup point' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><div class="well" style="padding:6px;">
                                <span id="dhlReceiverLabel"></span>
                                <button class="btn btn-primary btn-gk-primary btn-xs open-terminal-picker" data-target="dhlparcelReceiverPoint">{l s='Choose/Change' mod='globkuriermodule'}</button>
                            </div></div>
                        </div>
                        <div class="form-group row receiverAddressPointId receiverAddressPointIdfedex" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='FedEx' mod='globkuriermodule'}<br/>{l s='pickup point' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><div class="well" style="padding:6px;">
                                <span id="fedexReceiverLabel"></span>
                                <button class="btn btn-primary btn-gk-primary btn-xs open-terminal-picker" data-target="fedexReceiverPoint">{l s='Choose/Change' mod='globkuriermodule'}</button>
                            </div></div>
                        </div>
                        <div class="form-group row receiverAddressPointId receiverAddressPointIdgeneric" style="display:none;">
                            <label class="col-sm-4 col-form-label"><span id="genericReceiverCarrier"></span><br/>{l s='pickup point' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><div class="well" style="padding:6px;">
                                <span id="genericReceiverLabel"></span>
                                <button class="btn btn-primary btn-gk-primary btn-xs open-terminal-picker" data-target="genericReceiverPoint">{l s='Choose/Change' mod='globkuriermodule'}</button>
                            </div></div>
                        </div>
                        <div class="form-group row receiverAddressPointId receiverAddressPointIddpd" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='DPD Pickup' mod='globkuriermodule'}<br/>{l s='pickup point' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><div class="well" style="padding:6px;">
                                <span id="dpdReceiverLabel"></span>
                                <button class="btn btn-primary btn-gk-primary btn-xs open-terminal-picker" data-target="dpdpickupReceiverPoint">{l s='Choose/Change' mod='globkuriermodule'}</button>
                            </div></div>
                        </div>
                        <div class="form-group row">
                            <label class="col-sm-4 col-form-label">{l s='Content' mod='globkuriermodule'}</label>
                            <div class="col-sm-8">
                                <select id="pkg-content-select" class="form-control">
                                    <option value="">-- {l s='select' mod='globkuriermodule'} --</option>
                                </select>
                                <input id="pkg-content" type="text" class="form-control" style="margin-top:4px; display:none;" placeholder="{l s='Enter content' mod='globkuriermodule'}">
                            </div>
                        </div>
                        <div class="form-group row">
                            <label class="col-sm-4 col-form-label">{l s='Payment' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><select id="paymentSelect" class="form-control"></select><div id="paymentEmptyBox" class="alert alert-warning" style="display:none; margin:6px 0 0;"></div></div>
                        </div>

                        <div class="form-group row" id="codSwiftGroup" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='SWIFT/BIC code' mod='globkuriermodule'}</label>
                            <div class="col-sm-8">
                                <input type="text" id="codSwiftInput" class="form-control" style="text-transform:uppercase;" placeholder="e.g. BREXPLPWXXX" />
                                <span id="valErrCodSwiftFormat" class="text-danger" style="display:none;">{l s='Invalid SWIFT/BIC code format' mod='globkuriermodule'}</span>
                            </div>
                        </div>
                        <div class="form-group row" id="codAccountGroup" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='Account number to COD' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><input type="text" id="codAccountInput" class="form-control" /></div>
                        </div>
                        <div class="form-group row" id="codAccountHolderGroup" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='Name of account owner' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><input type="text" id="codAccountHolderInput" class="form-control" /></div>
                        </div>
                        <div class="form-group row" id="codAccountAddr1Group" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='Street of the account owner' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><input type="text" id="codAccountAddr1Input" class="form-control" placeholder="ulica i nr" /></div>
                        </div>
                        <div class="form-group row" id="codAccountAddr2Group" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='Postcode and city account owner' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><input type="text" id="codAccountAddr2Input" class="form-control" placeholder="00-000 Miasto" /></div>
                        </div>
                        <div class="form-group row" id="purposeGroup" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='Purpose of the shipment' mod='globkuriermodule'}</label>
                            <div class="col-sm-8">
                                <select id="purposeSelect" class="form-control">
                                    <option value="SOLD">{l s='Sold' mod='globkuriermodule'}</option>
                                    <option value="GIFT">{l s='Gift' mod='globkuriermodule'}</option>
                                    <option value="SAMPLE">{l s='Sample' mod='globkuriermodule'}</option>
                                    <option value="NOT_SOLD">{l s='Not for sale' mod='globkuriermodule'}</option>
                                    <option value="PERSONAL_EFFECTS">{l s='Personal effects' mod='globkuriermodule'}</option>
                                    <option value="REPAIR_AND_RETURN">{l s='Repair and return' mod='globkuriermodule'}</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group row" id="statesGroup" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='States/Regions' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><select id="statesSelect" class="form-control"></select></div>
                        </div>
                        <div class="form-group row" id="senderStatesGroup" style="display:none;">
                            <label class="col-sm-4 col-form-label">{l s='Sender states/regions' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><select id="senderStatesSelect" class="form-control"></select></div>
                        </div>
                        <div class="form-group row" id="commentsGroup">
                            <label class="col-sm-4 col-form-label">{l s='Comments' mod='globkuriermodule'}</label>
                            <div class="col-sm-8"><textarea id="commentsInput" class="form-control" rows="2"></textarea></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4" id="gkAddonsColumn" style="display:none;">
            <div class="col-lg-12 row" id="addonsListContainer" style="display:none;">
                <div class="panel">
                    <div class="panel-heading">{l s='Additional options' mod='globkuriermodule'}</div>
                    <div class="panel-body" id="addonsListBody">
                        <div id="serviceLabels" class="well" style="display:none; margin-bottom:10px;"></div>
                        <div id="addonsList" class="row" style="margin-bottom:10px;"></div>
                    </div>
                </div>
            </div>
            <!-- Section customs clearance: opens in a popup modal, see #customsModal below -->
            <div class="col-lg-12" id="customsContainer" style="display:none; margin-top: 20px;">
                <div class="panel">
                    <div class="panel-heading">{l s='Customs clearance' mod='globkuriermodule'}</div>
                    <div class="panel-body">
                        <div class="row">
                            <div class="col-lg-12 gk-customs-status-col" style="text-align:center;">
                                <button type="button" class="btn btn-warning" id="openCustomsModalBtn">
                                    {l s='Edit customs declaration' mod='globkuriermodule'}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>





        <!-- Section discount code and summary -->
        <div class="col-lg-12" id="summaryContainer" style="display:none; margin-top: 20px;">
           {* Items of the customs declaration, full width above the order summary (a long list does not fit
              the narrow addons column); one card per item on a phone - renderCustomsSummaryTable() *}
           <div class="panel gk-customs-items" id="customsItemsPanel" style="display:none;">
                <div class="panel-heading">
                    {l s='Items in the customs declaration' mod='globkuriermodule'} <span id="customsItemsCount"></span>
                </div>
                <div class="panel-body">
                    <div class="gk-customs-summary">
                        <table class="table table-condensed gk-customs-summary-table" id="customsSummaryTable" style="display:none;">
                            <thead>
                                <tr>
                                    <th>{l s='Description' mod='globkuriermodule'}</th>
                                    <th>{l s='Composition' mod='globkuriermodule'}</th>
                                    <th>{l s='Purpose' mod='globkuriermodule'}</th>
                                    <th>{l s='HS code' mod='globkuriermodule'}</th>
                                    <th>{l s='Quantity' mod='globkuriermodule'}</th>
                                    <th>{l s='Total value' mod='globkuriermodule'}</th>
                                </tr>
                            </thead>
                            <tbody id="customsSummaryTableBody"></tbody>
                        </table>
                    </div>
                    {* 10 items a page (renderCustomsItemsPager()) *}
                    <nav class="gk-customs-pager" id="customsItemsPager" aria-label="{l s='Customs items pages' mod='globkuriermodule'}" style="display:none;"></nav>
                </div>
           </div>
           <div class="panel">
                <div class="panel-heading">Podsumowanie zamówienia</div>
                <div class="panel-body">
                    <div id="discountAndSummary">
                        <div class="row">
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label class="control-label">{l s='Selected service' mod='globkuriermodule'}</label>
                                    <div id="summaryServiceName" class="form-control-static lead"></div>
                                </div>
                                <div id="summaryServiceLabels" class="well" style="display:none; margin-top:10px;"></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="form-group">
                                    <label class="control-label">{l s='Discount code' mod='globkuriermodule'}</label>
                                    <div class="row">
                                        <div class="col-sm-7"><input type="text" id="discountCodeInput" class="form-control" /></div>
                                        <div class="col-sm-5">
                                            <button class="btn btn-primary btn-gk-primary" id="applyDiscountBtn" type="button" style="margin-right:8px;">{l s='Apply' mod='globkuriermodule'}</button>
                                            <button class="btn btn-default" id="clearDiscountBtn" type="button">{l s='Clear' mod='globkuriermodule'}</button>
                                        </div>
                                    </div>
                                </div>
                                <div id="priceErrorBox" class="alert alert-warning" style="display:none;"></div>
                                {* DDP/DAP Premium duty calculation: waiting / in progress / error (renderCustomsCalcStatus()) *}
                                <div id="customsCalcStatus" style="display:none;"></div>
                                <div id="orderSummaryBox" class="well" style="margin-top:10px;">
                                    {* Each charge net, with its gross amount in brackets *}
                                    <div id="summaryRowBaseNet"><strong>{l s='Base price net' mod='globkuriermodule'}</strong>: <span id="summaryBaseNet">-</span> <span class="text-muted">(<span id="summaryBaseGross">-</span>)</span></div>
                                    <div id="summaryRowFuel"><strong>{l s='Fuel surcharge net' mod='globkuriermodule'}</strong>: <span id="summaryFuel">-</span> <span class="text-muted">(<span id="summaryFuelGross">-</span>)</span></div>
                                    <div id="summaryRowAddons"><strong>{l s='Additional services net' mod='globkuriermodule'}</strong>: <span id="summaryAddonsNet">-</span> <span class="text-muted">(<span id="summaryAddonsGross">-</span>)</span></div>
                                    <ul id="summaryAddonsList" class="gk-summary-addons" style="display:none;"></ul>
                                    <div id="summaryRowDiscount"><strong>{l s='Discount net' mod='globkuriermodule'}</strong>: <span id="summaryDiscount">-</span> <span class="text-muted">(<span id="summaryDiscountGross">-</span>)</span></div>
                                    <div id="summaryRowTotalNet"><strong>{l s='Total net' mod='globkuriermodule'}</strong>: <span id="summaryTotalNet">-</span></div>
                                    {* Laid out as GK's own order summary: the customs fees and duties above the total,
                                       then the total charged to the customs prepaid account and the taxes *}
                                    <div id="customsIncludedFees" class="gk-customs-included" style="display:none;"></div>
                                    <div id="summaryRowGross"><strong>{l s='Total gross' mod='globkuriermodule'}</strong>: <span id="summaryGross">-</span></div>
                                    <div id="summaryInvoiceCurrency" class="text-muted" style="display:none; font-size:12px;"></div>
                                    <div id="summaryRowVat" class="text-muted" style="font-size:12px;">{l s='incl. VAT' mod='globkuriermodule'} <span id="summaryVatLabel"></span>: <span id="summaryVat">-</span></div>
                                    <div id="customsPrepaidBox" class="gk-customs-prepaid" style="display:none;">
                                        <div class="gk-customs-prepaid-total">{l s='Total customs and tax charges paid from the prepaid account' mod='globkuriermodule'}: <strong id="customsPrepaidAmount"></strong></div>
                                        <div id="customsFutureTaxes" class="gk-customs-taxes" style="display:none;"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class=" col-lg-12 panel-footer" style="text-align: center;">
            <button
                type="button"
                id="sendOrderBtn"
                disabled
                class="btn btn-success btn-gk-success"
                style="padding: 12px 40px;"
            >
                <i class="icon-send" id="sendIcon"></i>
                <i class="icon-cog icon-spin" id="processingIcon" style="display:none;"></i>
                {l s='Send' mod='globkuriermodule'}
            </button>
        </div>
    </div>


    <div class="modal fade" id="terminalPickerModal" tabindex="-1" role="dialog"
         data-i18n-nearest="{l s='Points nearest to the address' mod='globkuriermodule'}"
         data-i18n-results="{l s='Search results' mod='globkuriermodule'}"
         data-i18n-select="{l s='Select' mod='globkuriermodule'}"
         data-i18n-choose="{l s='-- choose a sending point --' mod='globkuriermodule'}"
         data-i18n-loading="{l s='Loading...' mod='globkuriermodule'}"
         data-i18n-show-map="{l s='Show more on the map' mod='globkuriermodule'}"
         data-i18n-hide-map="{l s='Hide the map' mod='globkuriermodule'}"
         data-i18n-map-error="{l s='The map could not be loaded. Use the search instead.' mod='globkuriermodule'}"
         data-i18n-error="{l s='Pickup points could not be loaded. Try again in a moment.' mod='globkuriermodule'}"
         data-i18n-no-points="{l s='No pickup points found nearby. Search by town, street or point code.' mod='globkuriermodule'}"
         data-i18n-no-crossborder="{l s='No sending points available for this service.' mod='globkuriermodule'}">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h4 class="modal-title">{l s='Find a point' mod='globkuriermodule'}</h4>
          </div>
          <div class="modal-body gk-point-picker">
            <div id="terminalNearestPicker">
              <div class="input-group gk-pp-search">
                <input type="text" id="terminalQuery" class="form-control" autocomplete="off" placeholder="{l s='Post code, town, street or point code' mod='globkuriermodule'}">
                <span class="input-group-btn"><button type="button" class="btn btn-primary btn-gk-primary" id="terminalSearchBtn">{l s='Search' mod='globkuriermodule'}</button></span>
              </div>
              <p class="gk-pp-heading" id="terminalHeading">{l s='Points nearest to the address' mod='globkuriermodule'}</p>
              <p class="gk-pp-loader" id="terminalLoader" style="display:none;"><i class="icon-refresh icon-spin"></i> {l s='Loading...' mod='globkuriermodule'}</p>
              <ul class="gk-pp-list" id="terminalList"></ul>
              <button type="button" class="btn btn-link gk-pp-more" id="terminalMapToggle" aria-expanded="false">{l s='Show more on the map' mod='globkuriermodule'}</button>
              <div class="gk-pp-map" id="terminalMap" style="display:none;"></div>
            </div>
            <div id="terminalCrossborder" style="display:none;">
              <label for="terminalCrossborderSelect">{l s='Cross-border sending point' mod='globkuriermodule'}</label>
              <select id="terminalCrossborderSelect" class="form-control"></select>
            </div>
            <p class="gk-pp-empty" id="terminalHint" style="display:none;"></p>
            <div id="terminalErrorBox" class="alert alert-warning" style="display:none; margin-top:10px;"></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-default" data-dismiss="modal">{l s='Cancel' mod='globkuriermodule'}</button>
            <button type="button" class="btn btn-primary btn-gk-primary" id="terminalSaveBtn" data-dismiss="modal" disabled>{l s='Save' mod='globkuriermodule'}</button>
          </div>
        </div>
      </div>
    </div>
    <!-- Edit Sender Modal -->
    <div class="modal fade" id="senderEditModal" tabindex="-1" role="dialog">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h4 class="modal-title">{l s='Edit sender' mod='globkuriermodule'}</h4>
          </div>
          <div class="modal-body form-horizontal">
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Name' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="sender_edit_name" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Street' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="sender_edit_street" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='House number' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="sender_edit_houseNumber" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Postcode' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="sender_edit_postalCode" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='City' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="sender_edit_city" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Contact person' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="sender_edit_contact" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Phone' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="sender_edit_phone" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='E-mail' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="email" id="sender_edit_email" class="form-control"></div></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-default" data-dismiss="modal">{l s='Cancel' mod='globkuriermodule'}</button>
            <button type="button" class="btn btn-primary btn-gk-primary" id="saveSenderEdit" data-dismiss="modal">{l s='Save' mod='globkuriermodule'}</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Edit Receiver Modal -->
    <div class="modal fade" id="receiverEditModal" tabindex="-1" role="dialog">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h4 class="modal-title">{l s='Edit receiver' mod='globkuriermodule'}</h4>
          </div>
          <div class="modal-body form-horizontal">
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Name' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="receiver_edit_name" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Street' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="receiver_edit_street" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='House number' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="receiver_edit_houseNumber" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Postcode' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="receiver_edit_postalCode" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='City' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="receiver_edit_city" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Contact person' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="receiver_edit_contact" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='Phone' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="text" id="receiver_edit_phone" class="form-control"></div></div>
            <div class="form-group"><label class="col-lg-4 control-label">{l s='E-mail' mod='globkuriermodule'}</label><div class="col-lg-6"><input type="email" id="receiver_edit_email" class="form-control"></div></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-default" data-dismiss="modal">{l s='Cancel' mod='globkuriermodule'}</button>
            <button type="button" class="btn btn-primary btn-gk-primary" id="saveReceiverEdit" data-dismiss="modal">{l s='Save' mod='globkuriermodule'}</button>
          </div>
        </div>
        </div>
    </div>


    <!-- Customs clearance modal: content built dynamically by renderCustomsSection() -->
    <div class="modal fade" id="customsModal" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h4 class="modal-title">{l s='Customs clearance' mod='globkuriermodule'}</h4>
          </div>
          <div class="modal-body">
            <div class="row" id="customsBody"></div>
          </div>
          <div class="modal-footer">
            <span id="customsModalValidationMsg" class="text-danger pull-left" style="display:none; padding-top:6px;">{l s='Please fill in all required fields before closing.' mod='globkuriermodule'}</span>
            <button type="button" class="btn btn-primary btn-gk-primary" id="customsModalSaveBtn">{l s='Save and close' mod='globkuriermodule'}</button>
          </div>
        </div>
      </div>
    </div>

    {* JSON goes through a real HTML-escaped attribute (browser-decoded before JS reads it)
       instead of straight into <script> text, which HTML-escaping cannot pass through
       without corrupting the JSON's own quote characters. *}
    {include file=$gkTradeDocsI18nTpl}

    <div id="gk-all-templates-data" data-json="{$gk_all_templates_json|escape:'html':'UTF-8'}" style="display:none" aria-hidden="true"></div>
    <div id="gk-order-products-data" data-json="{$gk_order_products_json|escape:'html':'UTF-8'}" style="display:none" aria-hidden="true"></div>
    <div id="gk-customs-currencies-data" data-json="{if isset($gk_customs_currencies_json)}{$gk_customs_currencies_json|escape:'html':'UTF-8'}{else}[]{/if}" style="display:none" aria-hidden="true"></div>

    <script type="text/javascript">
        // Note: These will be mapped to Globkurier country IDs in JavaScript via ISO codes
        let package = [];
        let urlRedirect = '{$urlRedirect|escape:'javascript':'UTF-8'}';

        window.InitialValues = {
            sender : {
                name: '{$config->defaultSenderName|escape:'javascript':'UTF-8'}',
                personName: '{$config->defaultSenderPersonName|escape:'javascript':'UTF-8'}',
                street: '{$config->defaultSenderStreet|escape:'javascript':'UTF-8'}',
                houseNumber: '{$config->defaultSenderHouseNumber|escape:'javascript':'UTF-8'}',
                apartmentNumber: '{$config->defaultSenderApartmentNumber|escape:'javascript':'UTF-8'}',
                postCode: '{$config->defaultSenderPostCode|escape:'javascript':'UTF-8'}',
                city: '{$config->defaultSenderCity|escape:'javascript':'UTF-8'}',
                countryCode: '{$sender_country_iso|escape:'javascript':'UTF-8'}',
                countryId: null, // Will be set by JavaScript from ISO code
                phone: '{$config->defaultSenderPhoneNumber|escape:'javascript':'UTF-8'}',
                email: '{$config->defaultSenderEmail|escape:'javascript':'UTF-8'}',
            },
            {if isset($adress) && !empty($adress)}
            receiver : {
                personName: '{$adress->firstname|escape:'javascript':'UTF-8'} {$adress->lastname|escape:'javascript':'UTF-8'}',
                {if $splitedAddress != null}
                street: '{$splitedAddress.street|escape:'javascript':'UTF-8'}',
                houseNumber: '{$splitedAddress.houseNumber|escape:'javascript':'UTF-8'}',
                apartmentNumber: '{$splitedAddress.apartmentNumber|escape:'javascript':'UTF-8'}',
                {else}
                street: '{$adress->address1|escape:'javascript':'UTF-8'}',
                houseNumber: null,
                apartmentNumber: null,
                {/if}
                postCode: '{$adress->postcode|escape:'javascript':'UTF-8'}',
                city: '{$adress->city|escape:'javascript':'UTF-8'}',
                countryCode: '{$receiver_country_iso|escape:'javascript':'UTF-8'}',
                countryId: null, // Will be set by JavaScript from ISO code
                phone: '{if $adress->phone}{$adress->phone|escape:'javascript':'UTF-8'}{else}{$adress->phone_mobile|escape:'javascript':'UTF-8'}{/if}',
                email: '{if isset($customer->email)}{$customer->email|escape:'javascript':'UTF-8'}{else}null{/if}',
                stateId: {$adress->id_state|escape:'javascript':'UTF-8'},
                stateIso: '{$receiver_state_iso|escape:'javascript':'UTF-8'}',
            },
            {else}
            receiver : {},
            {/if}
            prestaCarrier : {
                id: {if $presta_carrier_id}{$presta_carrier_id|escape:'javascript':'UTF-8'}{else}null{/if},
                name: '{if $presta_carrier_name}{$presta_carrier_name|escape:'javascript':'UTF-8'}{/if}',
                limits: {
                    maxWeight: {$carrier_limits.max_weight|floatval},
                    maxWidth:  {$carrier_limits.max_width|floatval},
                    maxHeight: {$carrier_limits.max_height|floatval},
                    maxDepth:  {$carrier_limits.max_depth|floatval}
                }
            },
            defaultPackageInfo : {
                content: '{if $selected_template && $selected_template.contents}{$selected_template.contents|escape:'javascript':'UTF-8'}{else}{$config->defaultContent|escape:'javascript':'UTF-8'}{/if}',
                length : {if $selected_template && $selected_template.length}{$selected_template.length|floatval}{elseif $config->defaultDepth}{$config->defaultDepth|escape:'javascript':'UTF-8'}{else}null{/if},
                width  : {if $selected_template && $selected_template.width}{$selected_template.width|floatval}{elseif $config->defaultWidth}{$config->defaultWidth|escape:'javascript':'UTF-8'}{else}null{/if},
                height : {if $selected_template && $selected_template.height}{$selected_template.height|floatval}{elseif $config->defaultHeight}{$config->defaultHeight|escape:'javascript':'UTF-8'}{else}null{/if},
                weight : {if $effective_products_weight > 0}{$effective_products_weight|floatval}{elseif $selected_template && $selected_template.weight}{$selected_template.weight|floatval}{elseif $config->defaultWeight}{$config->defaultWeight|escape:'javascript':'UTF-8'}{else}null{/if},
                count  : {if $selected_template && $selected_template.quantity}{$selected_template.quantity|intval}{else}1{/if},
            },
            defaultPaymentType : '{if $selected_template && $selected_template.payment_type}{$selected_template.payment_type|intval}{else}{$default_payment_type|escape:'javascript':'UTF-8'}{/if}',
            defaultCodSwiftCode : '{$config->defaultCodSwiftCode|escape:'javascript':'UTF-8'}',
            defaultCodAccount : '{$config->defaultCodAccount|escape:'javascript':'UTF-8'}',
            defaultEoriNumber : '{$config->defaultEoriNumber|escape:'javascript':'UTF-8'}',
            defaultCodAccountHolderName : '{$config->defaultCodAccountHolderName|escape:'javascript':'UTF-8'}',
            defaultCodAccountHolderAddr1 : '{$config->defaultCodAccountHolderAddr1|escape:'javascript':'UTF-8'}',
            defaultCodAccountHolderAddr2 : '{$config->defaultCodAccountHolderAddr2|escape:'javascript':'UTF-8'}',
            defaultServiceCode : '{$config->defaultServiceCode|escape:'javascript':'UTF-8'}',
            moduleName : 'globkuriermodule',
            partialsPath : '../modules/globkuriermodule/views/templates/partials/',
            moduleApiUrl : '{$moduleApiUrl|escape:'javascript':'UTF-8'}',
            accountCurrency : '{$gkAccountCurrency|escape:'javascript':'UTF-8'}',
            currencyPrecisions : JSON.parse('{$gkCurrencyPrecisionsJson|escape:'javascript':'UTF-8'}'),
            langBilledIn: '{l s='Billed in %s' mod='globkuriermodule' js=1}',
            langInvoiceCurrency: '{l s='We will issue the invoice in %s' mod='globkuriermodule' js=1}',
            langCurrencyMismatch: '{l s='Your Globkurier account is billed in %1$s, but the offer was quoted in %2$s. The shipment was not sent - choose the carrier again, prices will be shown in %1$s.' mod='globkuriermodule' js=1}',
            langLabelError: '{l s='The label could not be downloaded.' mod='globkuriermodule' js=1}',
            langSessionExpired: '{l s='Your back office session has expired, so the shipment was not sent. Refresh the page (F5) and send it again.' mod='globkuriermodule' js=1}',
            langSubmitError: '{l s='The shipment could not be sent. Check the form and try again.' mod='globkuriermodule' js=1}',
            langNoPayments: '{l s='No payment method is available for this shipment in %s. Top up the pre-paid balance in this currency or contact Globkurier to enable the collective invoice.' mod='globkuriermodule' js=1}',
            langCurrencyUnknown: '{l s='We could not check the currency of your Globkurier account, so the shipment was not sent. Please try again in a moment.' mod='globkuriermodule' js=1}',
            tradeDocsUrl : '{$gkTradeDocsUrl|escape:'javascript':'UTF-8'}',
            apiBase : '{$gkApiBaseUrl|escape:'javascript':'UTF-8'}',
            login : '{$config->login|escape:'javascript':'UTF-8'}',
            password : '{$config->password|escape:'javascript':'UTF-8'}',
            apiKey : '{$config->apiKey|escape:'javascript':'UTF-8'}',
            token : '{$token|escape:'javascript':'UTF-8'}',
            clientId : '{$globClientId|escape:'javascript':'UTF-8'}',
            todayDate : '{date("Y-m-d")|escape:'javascript':'UTF-8'}',
            terminalCode : {if isset($terminalCode)}'{$terminalCode|escape:'javascript':'UTF-8'}'{else}null{/if},
            terminalType : {if isset($terminalType)}'{$terminalType|escape:'javascript':'UTF-8'}'{else}null{/if},
            terminalType2 : {if isset($terminalType)}'{$terminalType|escape:'javascript':'UTF-8'}'{else}'none'{/if},
            defaultInPostPoint : {if $config->defaultInPostPoint}'{$config->defaultInPostPoint|escape:'javascript':'UTF-8'}'{else}null{/if},
            prestaOrderId : '{$orderId|escape:'javascript':'UTF-8'}',
            collectionTypes: '',
            isoCode: '{$iso_code|escape:'javascript':'UTF-8'}',
            lang1: '{l s='Parameter' mod='globkuriermodule'}',
            lang2: '{l s='is required!' mod='globkuriermodule'}',
            lang3: '{l s='Contact person' mod='globkuriermodule'}',
            lang4: '{l s='Change address' mod='globkuriermodule'}',
            lang5: '{l s='Name' mod='globkuriermodule'}',
            lang6: '{l s='Street' mod='globkuriermodule'}',
            lang7: '{l s='House number' mod='globkuriermodule'}',
            lang8: '{l s='Apartment number' mod='globkuriermodule'}',
            lang9: '{l s='Postcode' mod='globkuriermodule'}',
            lang10: '{l s='City' mod='globkuriermodule'}',
            lang11: '{l s='Country' mod='globkuriermodule'}',
            lang12: '{l s='change' mod='globkuriermodule'}',
            lang13: '{l s='Phone' mod='globkuriermodule'}',
            lang14: '{l s='E-mail' mod='globkuriermodule'}',
            lang15: '{l s='Cancel' mod='globkuriermodule'}',
            lang16: '{l s='Save' mod='globkuriermodule'}',
            lang17: '{l s='Complete the recipients address before quoting' mod='globkuriermodule'}',
            langContentCustom: '{l s='Custom value' mod='globkuriermodule'}',
            langFromTemplate: '{l s='From template' mod='globkuriermodule'}',
            langFromTemplateTitle: '{l s='This is the service saved in your selected template' mod='globkuriermodule'}',
            langNoTemplate: '{l s='-- no template --' mod='globkuriermodule'}',
            langCodAmount: '{l s='COD amount' mod='globkuriermodule'}',
            langInsuranceAmount: '{l s='Insurance amount' mod='globkuriermodule'}',
            langAddonValue: '{l s='amount: %s' mod='globkuriermodule' js=1}',
            langDeclaredValue: '{l s='Declared value' mod='globkuriermodule'}',
            langStandardShipment: '{l s='Standard shipment' mod='globkuriermodule'}',
            langNonStandardShipment: '{l s='Non-standard shipment' mod='globkuriermodule'}',
            langInsuranceRequiredWarning: '{l s='Insurance is required for the selected options - please enter a value and select an insurance option' mod='globkuriermodule'}',
            langSentNumber: '{l s='SENT number' mod='globkuriermodule'}',
            langMarketplaceName: '{l s='Marketplace name' mod='globkuriermodule'}',
            langRequired: '{l s='required' mod='globkuriermodule'}',
            langIossNumber: '{l s='IOSS / OMP number' mod='globkuriermodule'}',
            langReturnShipmentName: '{l s='Return address name' mod='globkuriermodule'}',
            langReturnShipmentStreet: '{l s='Return address street' mod='globkuriermodule'}',
            langReturnShipmentHouseNumber: '{l s='Return address house number' mod='globkuriermodule'}',
            langReturnShipmentApartmentNumber: '{l s='Return address apartment number' mod='globkuriermodule'}',
            langReturnShipmentPostCode: '{l s='Return address postcode' mod='globkuriermodule'}',
            langReturnShipmentCity: '{l s='Return address city' mod='globkuriermodule'}',
            langSender: '{l s='Sender' mod='globkuriermodule'}',
            langReceiver: '{l s='Receiver' mod='globkuriermodule'}',
            langFix: '{l s='Fix' mod='globkuriermodule'}',
            langCustoms: '{l s='Customs clearance' mod='globkuriermodule'}',
            langAddCommodity: '{l s='Add item' mod='globkuriermodule'}',
            langRemoveCommodity: '{l s='Remove' mod='globkuriermodule'}',
            langTranslateToEn: '{l s='Translate to English' mod='globkuriermodule'}',
            langSuggestHsCode: '{l s='Suggest HS code' mod='globkuriermodule'}',
            langPl: '{l s='PL' mod='globkuriermodule'}',
            langEn: '{l s='EN' mod='globkuriermodule'}',
            langTotalWeight: '{l s='Total weight' mod='globkuriermodule'}',
            langCustomsSectionSender: '{l s='Sender (customs)' mod='globkuriermodule'}',
            langCustomsSectionReceiver: '{l s='Receiver (customs)' mod='globkuriermodule'}',
            langCustomsSectionCommodities: '{l s='Items' mod='globkuriermodule'}',
            langCustomsSectionSummary: '{l s='Summary' mod='globkuriermodule'}',
            langCustomsSectionDetails: '{l s='Details' mod='globkuriermodule'}',
            langCommodityItem: '{l s='Item' mod='globkuriermodule'}',
            langWeightExceedsOrder: '{l s='Total customs weight exceeds the shipment weight' mod='globkuriermodule'}',
            langCustomsFees: '{l s='Customs fees' mod='globkuriermodule' js=1}',
            langCustomsDuties: '{l s='Duties' mod='globkuriermodule'}',
            langCustomsTaxes: '{l s='Future tax payments' mod='globkuriermodule' js=1}',
            langRate: '{l s='rate' mod='globkuriermodule'}',
            langCustomsIncludedFees: '{l s='Includes customs and tax fees' mod='globkuriermodule' js=1}',
            langCustomsCalcWaiting: '{l s='The customs duty is calculated once the shipment details and the customs declaration are complete.' mod='globkuriermodule' js=1}',
            langCustomsCalcLoading: '{l s='Calculating customs duty...' mod='globkuriermodule' js=1}',
            langCustomsCalcConfigUnavailable: '{l s='GlobKurier could not confirm the customs requirements for this route. Retry the calculation.' mod='globkuriermodule' js=1}',
            langCustomsCalcError: '{l s='The customs duty could not be calculated. The shipment cannot be placed with DDP/DAP Premium until it is.' mod='globkuriermodule' js=1}',
            langCustomsCalcLocked: '{l s='GlobKurier no longer allows changes to this order.' mod='globkuriermodule' js=1}',
            langCustomsCalcServerError: '{l s='GlobKurier server error' mod='globkuriermodule' js=1}',
            langCustomsCalcCheckData: '{l s='Check the receiver state/province (USA, Canada), postcode and city, and the HS codes of the items.' mod='globkuriermodule' js=1}',
            langCustomsCalcRetry:'{l s='Retry calculation' mod='globkuriermodule' js=1}',
            langValRequired: '{l s='This field is required.' mod='globkuriermodule' js=1}',
            langValMaxLength: '{l s='Maximum %s characters.' mod='globkuriermodule' js=1}',
            langValMinLength: '{l s='Minimum %s characters.' mod='globkuriermodule' js=1}',
            langValGreaterThan: '{l s='Value must be greater than %s.' mod='globkuriermodule' js=1}',
            langValGreaterOrEqual: '{l s='Value must be at least %s.' mod='globkuriermodule' js=1}',
            langValLessThan: '{l s='Value must be less than %s.' mod='globkuriermodule' js=1}',
            langValLessOrEqual: '{l s='Value must be at most %s.' mod='globkuriermodule' js=1}',
            langValPrecision: '{l s='Maximum %s decimal places.' mod='globkuriermodule' js=1}',
            langValDate: '{l s='Enter a valid date (YYYY-MM-DD).' mod='globkuriermodule' js=1}',
            langValInvalid: '{l s='Invalid value.' mod='globkuriermodule' js=1}',
            langValPlMax: '{l s='PL: maximum %s characters.' mod='globkuriermodule' js=1}',
            langValEnMax: '{l s='EN: maximum %s characters.' mod='globkuriermodule' js=1}',
            langDeclaredValueFromCustoms: '{l s='From the customs declaration' mod='globkuriermodule' js=1}',
            langDeclaredValueFromCustomsEmpty: '{l s='Will be filled in from the customs declaration' mod='globkuriermodule' js=1}',
            langChooseOneOption: '{l s='Select one of the options' mod='globkuriermodule' js=1}',
            langOffers: '{l s='Offers' mod='globkuriermodule' js=1}',
            langOffersOf: '{l s='%1$s of %2$s offers' mod='globkuriermodule' js=1}',
            langOffersNone: '{l s='No services found' mod='globkuriermodule' js=1}',
            langOffersNoneFiltered: '{l s='No offers match the selected filters.' mod='globkuriermodule' js=1}',
            langOffersLoading: '{l s='Searching for offers...' mod='globkuriermodule' js=1}',
            langOffersError: '{l s='The offers could not be loaded. Check the shipment details and try again.' mod='globkuriermodule' js=1}',
            langOffersSort: '{l s='Sort' mod='globkuriermodule' js=1}',
            langOffersSortRecommended: '{l s='Recommended' mod='globkuriermodule' js=1}',
            langOffersSortPrice: '{l s='Cheapest' mod='globkuriermodule' js=1}',
            langOffersSortDelivery: '{l s='Fastest' mod='globkuriermodule' js=1}',
            langOffersSortRecommendedDesc: '{l s='Best balance of delivery time and price. Offers we recommend appear first.' mod='globkuriermodule' js=1}',
            langOffersSortPriceDesc: '{l s='Lowest price first. Delivery time does not affect the order.' mod='globkuriermodule' js=1}',
            langOffersSortDeliveryDesc: '{l s='Shortest delivery time first. If times are equal, the cheaper offer comes first. Offers without a delivery time are listed last.' mod='globkuriermodule' js=1}',
            langCustomsItemsPrev: '{l s='Previous' mod='globkuriermodule' js=1}',
            langCustomsItemsNext: '{l s='Next' mod='globkuriermodule' js=1}',
            langCustomsItemsPage: '{l s='Page %1$s of %2$s' mod='globkuriermodule' js=1}',
            langCustomsItemsRange: '{l s='items %1$s-%2$s of %3$s' mod='globkuriermodule' js=1}',
            langOffersHolidayInfo: '{l s='Holiday information' mod='globkuriermodule' js=1}',
            langAddonsError: '{l s='The additional services could not be loaded.' mod='globkuriermodule' js=1}',
            langOffersCollection: '{l s='Sending' mod='globkuriermodule' js=1}',
            langOffersDelivery: '{l s='Delivery' mod='globkuriermodule' js=1}',
            langOffersCarrier: '{l s='Carrier' mod='globkuriermodule' js=1}',
            langOffersAll: '{l s='All' mod='globkuriermodule' js=1}',
            langOffersAllCarriers: '{l s='All carriers' mod='globkuriermodule' js=1}',
            langOffersCollectionPickup: '{l s='Courier pickup' mod='globkuriermodule' js=1}',
            langOffersDeliveryPickup: '{l s='To the address' mod='globkuriermodule' js=1}',
            langOffersPoint: '{l s='Point' mod='globkuriermodule' js=1}',
            langOffersOtherMethod: '{l s='Other method' mod='globkuriermodule' js=1}',
            langOffersShowMore: '{l s='Show remaining offers (%s)' mod='globkuriermodule' js=1}',
            langOffersShowLess: '{l s='Show fewer offers' mod='globkuriermodule' js=1}',
            langOffersSelect: '{l s='Select offer' mod='globkuriermodule' js=1}',
            langOffersDetails: '{l s='More information' mod='globkuriermodule' js=1}',
            langOffersDetailsLink: '{l s='Offer details' mod='globkuriermodule' js=1}',
            langOffersAvgDelivery: '{l s='Average delivery time' mod='globkuriermodule' js=1}',
            langOffersDay: '{l s='%s day' mod='globkuriermodule' js=1}',
            langOffersDays: '{l s='%s days' mod='globkuriermodule' js=1}',
            langOffersGross: '{l s='Gross' mod='globkuriermodule' js=1}',
            langOffersNet: '{l s='Net' mod='globkuriermodule' js=1}',
            langOffersSendingBy: '{l s='Sending: %s' mod='globkuriermodule' js=1}',
            langOffersDeliveryBy: '{l s='Delivery: %s' mod='globkuriermodule' js=1}',
            langOffersParcel: '{l s='Parcel' mod='globkuriermodule' js=1}',
            langAltGroupDefault: '{l s='Required option' mod='globkuriermodule' js=1}',
            langAltGroupReceiver: '{l s='Receiver type' mod='globkuriermodule' js=1}',
            langAltGroupTradeDocuments: '{l s='Customs documents' mod='globkuriermodule' js=1}',
            langAltGroupDuty: '{l s='Customs duty payer' mod='globkuriermodule' js=1}',
            langAltGroupDelivery: '{l s='Delivery' mod='globkuriermodule' js=1}',
            langAltGroupPickup: '{l s='Pickup' mod='globkuriermodule' js=1}',
        };

        try {
            window.GkTemplates = JSON.parse(document.getElementById('gk-all-templates-data').getAttribute('data-json') || '[]');
        } catch (e) {
            window.GkTemplates = [];
        }
        try {
            window.GkOrderProducts = JSON.parse(document.getElementById('gk-order-products-data').getAttribute('data-json') || '[]');
        } catch (e) {
            window.GkOrderProducts = [];
        }
        try {
            window.GkCustomsCurrencies = JSON.parse(document.getElementById('gk-customs-currencies-data').getAttribute('data-json') || '[]');
        } catch (e) {
            window.GkCustomsCurrencies = [];
        }
        window.GkSelectedTemplateId = {if $selected_template}{$selected_template.id_template|intval}{else}0{/if};
        window.GkSelectedTemplateServiceId = {if $selected_template && $selected_template.gk_product_id}{$selected_template.gk_product_id|intval}{else}0{/if};

        $(document).ready(function() {
            $(document).on('click', '.searchTerminals', function() {
                setTimeout(function() {
                    $('.select2').select2();
                }, 2500)
                $('.select2').select2();
            });
            $('.select2').select2();
        });
    </script>
    {/if}
