=== Traveeka Lead Bridge for Odoo CRM ===
Contributors: traveeka
Tags: crm, leads, odoo, contact form 7, wpforms
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send Contact Form 7, WPForms, Gravity Forms, Elementor Pro and Fluent Forms submissions to Odoo CRM as leads, in the background and with retries.

== Description ==

Traveeka Lead Bridge for Odoo CRM turns website form submissions into `crm.lead` records in Odoo.

**The plugin works best with the Odoo external API.** On Odoo Online the API is only included in the *Custom* pricing plan, not in *One App Free* or *Standard*. Without the API, the plugin can send each submission as an e-mail to your Odoo sales team, with fewer features. See the FAQ.

* **Supported form plugins:** Contact Form 7, WPForms, Gravity Forms, Elementor Pro Forms and Fluent Forms. Each integration only loads when its form plugin is active.
* **Per-form field mapping** to the lead fields title (`name`), contact name, e-mail, phone, company name and notes. Unmapped fields can be added to the notes automatically.
* **No duplicate contacts:** the e-mail address is looked up in `res.partner`; an existing contact is linked, otherwise one is created (optional). The phone number of an existing contact is never overwritten.
* **Marketing attribution (optional, off by default):** first-touch `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content` and `gclid` can be captured in a first-party cookie and linked to Odoo's UTM source, medium and campaign. The gclid can be written to a custom field.
* **Reliable delivery:** submissions are queued with Action Scheduler and sent in the background, so a slow or unavailable Odoo never slows down or breaks your forms. Failed sends are retried with exponential backoff, and you get an e-mail when a lead could not be sent.
* **Log with retry:** every submission is listed under *Lead Bridge → Log* with status, attempts, Odoo lead link and error message. Entries can be retried or deleted (also in bulk).
* **Odoo 20 and older:** uses the JSON-2 API (`/json/2/…`, bearer API key) on Odoo 19+ and falls back to XML-RPC on Odoo 18 and older. The version is detected automatically.
* **Passwords and payment cards stay on your site:** password and payment card fields of the supported form plugins cannot be mapped and are never logged or sent to Odoo.
* **Privacy:** log retention period, integration with WordPress' personal data export/erase tools and a suggested privacy policy text.
* Translations: English, Dutch (nl_NL, nl_BE) and French (fr_FR, fr_BE).

Traveeka Lead Bridge for Odoo CRM is developed by Traveeka BV, an independent third party. It is not developed, endorsed or supported by Odoo S.A. Odoo is a trademark of Odoo S.A.

= Developers =

Filters: `lead_bridge_odoo_integrations` (add your own form integration), `lead_bridge_odoo_should_send`, `lead_bridge_odoo_lead_data`, `lead_bridge_odoo_capture_attribution` (e.g. connect to your consent tool), `lead_bridge_odoo_cookie_days`, `lead_bridge_odoo_http_timeout`, `lead_bridge_odoo_retry_base_delay`.
Action: `lead_bridge_odoo_job_processed`.

The Odoo client, mapping engine and queue logic live in `/lib` (namespace `Traveeka\LeadBridge\Core`) and have no WordPress dependency.

== External services ==

This plugin connects to **the Odoo instance you configure** (Odoo Online, Odoo.sh or a self-hosted Odoo server). It is needed to create leads and contacts in your CRM. No other external service is contacted. When you choose delivery by e-mail, the same form data is sent with the mail system of your WordPress site to the e-mail address you enter, and the Odoo API is not used.

What is sent and when:

* **When a visitor submits a mapped form** (in the background, via Action Scheduler): the mapped form values (for example name, e-mail address, phone number, company and message), the page URL of the form (without the query string, so without any codes in the link) and – if you have switched on attribution capture (off by default) – the visitor's first-touch campaign data (utm parameters, gclid, landing page and external referrer). The plugin searches `res.partner` by e-mail address, may create a contact and UTM records, and creates a `crm.lead`.
* **When an administrator clicks "Test connection"** or the Odoo version is detected: a version request (`/web/webclient/version_info`) and a count of leads and contacts.
* Your Odoo API key (and for Odoo 18 and older, the username and database) are sent with every request to authenticate.

The data is sent only to the URL entered in the plugin settings (or defined in `wp-config.php`); redirects to another address are not followed. Odoo is a service provided by Odoo S.A.: [Legal terms](https://www.odoo.com/legal), [Privacy policy](https://www.odoo.com/privacy). For a self-hosted Odoo, the terms and privacy policy of your own hosting apply.

== Installation ==

Before you start: on Odoo Online, check that your database is on the *Custom* pricing plan. On *One App Free* or *Standard* the API is not available: choose *E-mail to the sales team* in step 3 and skip step 2.

1. Upload the zip via *Plugins → Add New → Upload Plugin* and activate it.
2. In Odoo, create an API key: *Preferences → Account Security → New API Key* (Odoo 20: *Create API Key*, not the read-only one, and choose the scope *RPC*, not *MCP*). The user needs access to the CRM (create leads) and Contacts.
3. Go to *Lead Bridge → Settings*, enter the Odoo URL, database and API key (and for Odoo 18 or older the username), save and click **Test connection**.
4. Go to *Lead Bridge → Forms*, open a form, enable it and map at least an e-mail or phone field.

Optionally define the Odoo URL and API key in `wp-config.php` instead of storing them in the database:

`define( 'LEAD_BRIDGE_ODOO_URL', 'https://example.odoo.com' );`
`define( 'LEAD_BRIDGE_ODOO_API_KEY', 'your-key' );`

Both constants take precedence over the settings screen. Define them together: the key can then only be sent to that URL. **On a multisite network** `LEAD_BRIDGE_ODOO_API_KEY` is ignored unless `LEAD_BRIDGE_ODOO_URL` is defined as well, so that a site administrator cannot send the shared key to another server.

On a multisite network, an Odoo URL entered in the settings must be a public address on port 80, 443 or 8080. For an Odoo server on an internal address or on another port, such as 8069, define `LEAD_BRIDGE_ODOO_URL` in `wp-config.php`.

== Frequently Asked Questions ==

= Is this an official Odoo plugin? =

No. Traveeka Lead Bridge for Odoo CRM is developed by Traveeka BV, an independent third party. It is not developed, endorsed or supported by Odoo S.A. Odoo is a trademark of Odoo S.A.

= Does this work with my Odoo plan? =

The API connection needs the external API of Odoo. According to the Odoo documentation, that API is only available on *Custom* pricing plans and not on *One App Free* or *Standard*. Check the [Odoo pricing page](https://www.odoo.com/pricing-plan) or ask Odoo if you are not sure which plan you have. A self-hosted Odoo Community server has no pricing plan and works as well.

= What is different when leads are sent by e-mail? =

Each submission is sent to the e-mail alias of your sales team (in Odoo: *CRM → Configuration → Sales Teams*) and Odoo creates the lead. Compared with the API:

* The message, phone number, company and campaign data are in the e-mail on the lead, not in separate fields.
* New contacts and UTM records are not created.
* The log shows that the e-mail was sent, not that Odoo created the lead.
* With *This website* as sender, Odoo shows the address of your website on the lead; the address of the visitor is in the message. Odoo also refuses e-mails after 20 leads from the same sender in 2 hours, unless you add that address to the allowed senders of the Odoo mail gateway.
* With *The visitor* as sender, Odoo shows the right address, but mail servers may refuse the e-mail because your website is not allowed to send for that domain. Many SMTP plugins also replace the sender.

= Does a problem in Odoo break my forms? =

No. Submissions are stored and queued first; sending happens in the background. If Odoo is unreachable, the plugin retries with increasing delays (1, 2, 4, 8 … minutes): 10 attempts in about 8.5 hours by default. After a timeout or a lost connection while creating the lead, it waits at least 6 hours, because the lead may already exist. Permanent errors (for example missing access rights) are shown in the log and can be retried manually after fixing them. When the plugin stops trying, it sends an e-mail (at most one per hour, without visitor data) to the address in the settings, by default the administrator of the site.

= Why do I have to enter the API key again after changing the Odoo URL? =

A stored API key belongs to the server it was entered for. When the scheme, host or port of the Odoo URL changes, the stored key is removed so it is never sent to another server. Enter the new URL and the API key together to change both at once.

= The connection test says that the Odoo URL redirects. What now? =

The plugin does not follow redirects, because that could send your API key to another address. Enter the final URL, for example with `https://` and the exact host name you see in the browser when you are logged in to Odoo.

= Why is the submitted phone number in the notes instead of the phone field? =

Odoo copies the phone number of a lead to the linked contact. When the e-mail address belongs to a contact that already has another phone number, the plugin puts the submitted number in the lead notes, so that a form can never change the number of an existing contact.

= Which Contact Form 7 fields are sent? =

Only fields that are added with a form tag. Inputs typed as plain HTML in the form template are ignored.

= Does this need WP-Cron? =

Action Scheduler is bundled and runs through WP-Cron and async requests. On low-traffic sites a real cron job calling `wp-cron.php` is recommended.

= Is the attribution cookie a tracking cookie? =

It is a first-party marketing cookie (`lbo_attribution`, 90 days) and it is off by default. When you switch it on in the settings, it is only set when a visitor arrives with utm parameters or a gclid. Mention it in your cookie policy, and use the `lead_bridge_odoo_capture_attribution` filter to tie it to your consent banner.

= How do I store the gclid in Odoo? =

Create a custom field on the Lead model (for example with Odoo Studio: `x_studio_gclid`) and enter its technical name in the settings. The gclid is always included in the lead notes as well.

== Screenshots ==

1. Settings: Odoo connection, lead options, attribution, retries and log retention.
2. Per-form field mapping to the Odoo lead fields.
3. Log with status, attempts, a link to the Odoo lead and the error message, with retry and bulk actions.

== Changelog ==

= 1.0.1 =
* Reliability: when the connection to Odoo is lost after the lead was sent, the next attempt now also waits at least 6 hours, so that no double lead is created. Before, it was retried after about 1 minute.
* Reliability: a timeout while connecting, before anything was sent, gets the normal short delay again.

= 1.0.0 =
* First release.
* Privacy: the page URL is sent without user name, password, query string and fragment; only a numeric `p` or `page_id` is kept.
* Privacy: exporting and erasing personal data also handles more than 500 log entries for one e-mail address.
* Multisite: an Odoo server on an internal address or on a port other than 80, 443 or 8080 needs `LEAD_BRIDGE_ODOO_URL` in `wp-config.php`.
* Privacy: a Fluent Forms group or repeater with a password field in it is not logged or sent.
* Reliability: the same log entry is never sent twice at the same time, and an unreadable answer from Odoo after creating a lead no longer causes an automatic retry.
* Reliability: after a timeout while creating a lead, the next attempt follows after at least 6 hours, so that you can check in Odoo whether the lead exists.
* Security: answers from Odoo larger than 2 MB, and XML answers with a DOCTYPE, are refused.

== Upgrade Notice ==

= 1.0.1 =
Prevents a double lead in Odoo after a lost connection.

= 1.0.0 =
First release.
