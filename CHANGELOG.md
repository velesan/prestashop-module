## [3.8.0] - unreleased
+ Fixed: shipments were quoted in PLN while GlobKurier invoiced them in the account currency; the shipment form now quotes, validates and places orders in the GlobKurier account's billing currency (offers, addons, payments, order summary, customs calculation)
+ Shipment form: right before sending, the account currency is checked again with GlobKurier; if it changed since the quote (or cannot be checked) the shipment is not sent and the offers are quoted again
+ Shipment form: "Billed in ..." next to the carrier price and "We will issue the invoice in ..." in the summary; amounts formatted to the currency's precision (CZK and HUF without decimals); offers priced 0 are hidden
+ Settings, Payment tab: new "Billing currency" section - choose GlobKurier's billing currency for the whole account, with a preview of the pre-paid balance in the chosen currency and a warning when it is 0 while funds are in another currency; locked for subaccounts
+ Pre-paid balance shown in the account currency, balances in other currencies listed below it
+ Config page: default service and template editor prices in the account currency instead of a fixed "zł"
+ Template editor: additional services show their net price in the account currency; the services and prices are quoted again after the billing currency is changed
+ Shipment form: COD and insurance amount fields show the currency the amount is entered in (e.g. CZK for COD to Czechia); the COD amount is copied to insurance only when both use the same currency
+ Order summary: each additional service listed with its net (gross) price and, for COD and insurance, the amount entered
+ Security: the GlobKurier token is no longer embedded in the config page; the default service search goes through the shop's server
+ Security: the package content list request uses only country codes known to the shop
+ Translations: removed entries no longer used by the module
+ Fixed: "Download label" (shipment form, shipment history, order page) saved a broken PDF or showed raw JSON when GlobKurier refused the label (e.g. a cancelled shipment); GlobKurier's message is shown instead
+ Shipment form: a clear message when the back office session has expired (PrestaShop 9 token) instead of "could not check the currency"
+ Shipment form: a message instead of an empty payment list when no payment method is available in the billing currency

## [3.7.0] - 2026-12-16
+ Pickup points for any GlobKurier carrier in any country, Packeta included: a PrestaShop carrier is bound to a GlobKurier carrier and service code on the config page, replacing the fixed list of 6 carriers (existing settings migrated)
+ Checkout lists the 5 pickup points nearest to the delivery address, with distance; search by town, street or point code; the map shows the points found
+ Pickup points fetched through the shop's server with the shop's GlobKurier account (cached), instead of from the customer's browser
+ Map library loaded only when the customer opens the map
+ Shipment form: the receiver and sending point picker lists the 5 points nearest to the address, with distance; search as you type by post code, town, street or point code; the map shows the points found
+ Shipment form: a cross-border sending point is chosen from a list of GlobKurier hubs
+ Shipment form: receiver point picker for every point carrier, Packeta included; the point picked in the cart is preselected
+ Fixed: Irish Eircodes with a space found points across the whole city instead of the nearest
+ Fixed: the shipment form required a declared value and purpose for every international shipment (e.g. Poland to Czechia) and prefilled the declared value with 0; now only when GlobKurier requires them, with a minimum of 1
+ Local pickup point files (PACZKOMAT.json, PACZKA_W_RUCHU.json) and the "Update pickup points cache" button removed: points are always fetched live from GlobKurier (old files deleted on upgrade)
+ Requires PrestaShop 1.7.7 or newer (PrestaShop 1.6 checkout widget removed)

## [3.6.1] - 2026-11-23
+ Fixed: config page unstyled on PrestaShop 1.7 since 3.4.0 (back office stylesheet not loaded)
+ Fixed: saving the config did nothing when a required field in another tab was empty; the form now opens that tab
+ Order summary shows base price, fuel surcharge, addons and discount as net (gross), then total net, total gross and VAT

## [3.6.0] - 2026-11-06
+ Customs documents: upload, delete and send PDF documents required by the carrier for placed customs shipments
+ Shipments with a customs declaration flagged (gk_orders.has_customs)
+ DDP/DAP Premium duty calculation shown in the order summary before sending, calculated once per data set
+ Duty calculation sends the receiver's state/province; landed cost errors shown with what to check
+ GlobKurier's 403 [] on a customs route treated as a retryable calculation error
+ Fixed: GlobKurier "general" order errors (e.g. prepaid balance too low) replaced by a generic message
+ Declared value taken from the customs declaration
+ Customs declaration currency taken from the order (then shop default, then PLN); item values converted
+ Customs items listed full width above the order summary, 10 per page
+ Customs form validation based on GlobKurier's constraints
+ Radio-type customs fields shown as radio buttons; amounts accept a decimal comma
+ Offer list as on GlobKurier's search page: sorting, filters (incl. Crossborder), carrier tiles, promo ribbons, holiday notices
+ Shipment parameters shown as a summary with "Change details"; changing them requires picking an offer again
+ Fixed: "Show all carriers" switch had no effect for courier carriers
+ Template picker moved into "Choose delivery"; changing the template re-quotes the offers
+ GlobKurier API rate limit (429) message shown instead of a generic error
+ Required addon groups shown as required radio groups
+ Sender's dangerous goods declaration required before sending; ADR addons hidden
+ Fixed: changing the sending method cleared the selected addons
+ Fixed: international phone prefix could be dropped
+ PrestaShop 9.2 One Page Checkout: pickup point widget kept across carrier list refreshes, order blocked without a pickup point, search follows the delivery address
+ Fixed: PHP 8-only syntax broke the module on PHP 7.1-7.4 (PrestaShop 1.7)
+ Fixed: "new version available" notice never shown (GitHub repository moved)
+ PrestaShop Addons Validator fixes; LF line endings and dev files left out of the package

## [3.5.0] - 2026-09-18
+ Customs declaration form for international shipments: generic renderer driven entirely by GlobKurier's own /customs/config field metadata (sections, dual-language description/composition/purpose, commodities, EORI, invoice details)
+ Estimated customs duty/fees preview before placing the order, reused across order pricing and order creation
+ Field length limits enforced live (matching GlobKurier's actual validation) with a character counter and translation truncation, instead of failing only after submission
+ Fixed: mutually exclusive duty-payer addons (DDP/DAP/marketplace VAT) could both end up selected and sent, rejected by the API
+ Fixed: declared value field only appeared when a priced addon existed for the route, even when GlobKurier required it for customs
+ Added return shipment address fields
+ Localized the shipment purpose dropdown (was showing raw internal codes)
+ Fixed: US/Canada phone numbers losing a digit during formatting
+ Save and close validation on the customs form, highlighting exactly what's missing

## [3.4.0] - 2026-09-03
+ Config page redesigned: sidebar navigation with 7 sections (Account & login,  Sender, Shipment settings, Operators, Templates, Payments, Labels & statuses),  replacing the old flat form
+ Template management: create, edit, delete, set default shipment templates; sync templates from GlobKurier API; package type, sending/delivery method added
+ Auto-select template by PS carrier on order placement, fallback to default
+ New DB table gk_template (renamed from globkurier_template), migrated from config
+ COD SWIFT/BIC field for foreign bank accounts
+ Payments tab redesigned around GlobKurier's actual billing model (pre-paid balance vs. deferred collective invoice), with live balance display
+ Order form: dropped bank transfer/online as customer-facing payment options
+ Fixed: payment method mismatch between config page and order form
+ Fixed: template import from GlobKurier API only ever populated name/content
+ Fixed: front checkout pickup-point widget bugs on PS 1.7/8/9 (duplicate Select2 init, missing Select2 CSS on PS8/9, PS1.7 theme race hiding the map, search query overwritten by stale auto-search)
+ Fixed: logging out and reloading silently logged the user back in (Post/Redirect/Get for the login form)
+ Non-account tabs now fully hidden (not just their nav buttons) while logged out
+ PrestaShop Addons Validator compliance fixes
+ Translations PL/EN extended for new UI

## [3.3.6] - 2026-07-27
+ Tracking code fetched automatically after order placement
+ Refactor Order history page
+ Pickup point selection restored when customer navigates back to delivery step in checkout
+ Auto-fill parcel weight, content and payment method from order data
+ Carrier dimension and weight limits validated before pricing request
+ Units (kg, cm) displayed after carrier name in results
+ Address splitter improved with EU/US street patterns
+ Fixed: pickup point not required for all point-type carriers
+ Fixed: checkout submit button disabled by PrestaShop before pickup validation ran
+ Pickup widget now renders for all carrier types on PS 1.7, 8 and 9 (switched from displayCarrierExtraContent to displayAfterCarrier hook)
+ Pickup widget relocated into carrier row (above submit button) via JS DOM move
+ Fixed: Polish translations missing for pickup widget
+ Fixed: duplicate Select2 CSS asset loading removed

## [3.3.5] - 2026-04-17
+ block duplicate orders
+ fix pickup widget in PS8
+ restore terminal in order form

## [3.3.4] - 2026-04-14
+ Fixed CSS style conflicts

## [3.3.3] - 2026-04-01
+ Added order customs sending and CROSSBORDER collection type
+ Added carrier description and collectionType label on products list
+ Improved GitHub release information
+ Fixed terminalCode error, group margin and missing translations

## [3.3.2] - 2026-03-03
+ Refactor variables using namespaces and IIFE
+ Fix for displaying points in the Hummingbird theme
+ Add Insurance Premium support


## [3.3.1] - 2025-11-26
+ Replace Google Maps API with Leaflet

## [3.3.0] - 2025-09-15
+ Migrated js script
+ Fixed controller issues
+ Resolved compatibility issues with latest PrestaShop versions

## [3.2.0] - 2025-09-15

+ Added discount code and order summary section
+ Display of detailed pricing information (net, gross, discount, VAT, fuel surcharge)
+ Fix the layout grid of the list of carriers
+ Added support for PrestaShop 8.x and 9.x
+ Overall improvements and bug fixes
+ Fixed security issues

## [3.1.1] - 2024-09-30

+ Initial version of Globkurier module
+ Basic parcel shipping functionality
+ Integration with PrestaShop system
