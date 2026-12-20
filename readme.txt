=== Miraqceed Gated Download Links for Contact Form 7 ===
Contributors: miraqceed
Tags: contact form 7, download, gated content, lead generation, whitepaper
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send a time-limited download link to people who submit a Contact Form 7 form, and keep a record of every request.

== Description ==

Miraqceed Gated Download Links for Contact Form 7 sends people who submit a Contact Form 7 form an email with a download link that expires after the number of days you choose, and records each request so you can see who asked for what. It is for sites that offer a white paper, a catalog, case studies or any other file behind a form.

= How it works =

1. Add a document: upload the file and choose how many days the link stays valid.
2. Turn on sending documents in your Contact Form 7 form, and put `[download_link]` in Mail (2).
3. When someone submits the form, they receive an email with the time-limited download link.
4. After the link expires, the page that opens from it says so and, in most cases, shows a button to request the document again (see the FAQ below).

= Features =

* Upload a file once and attach it to any Contact Form 7 form.
* The link is sent in Mail (2) with the mail-tags `[download_link]` and `[download_expires]`.
* Links expire (7 days by default). An expired link shows a clear message and a button to request the document again. It leads to the page where the form was filled in, or to the page you set on the document.
* Files are kept in a private folder and handed out only through the link.
* A list of requests with date, document, company, name, email and the number of downloads, with CSV export.
* Records are deleted automatically after the number of days you set (365 by default).
* Works with the WordPress personal data export and erase tools.
* Pushes a `material_request` event to the page's `dataLayer` so that Google Tag Manager can count requests.
* One form can send many documents: each document has its own shortcode for the page.
* Japanese translation included.
* Sends nothing to outside services and loads no tracking script.

= 日本語での説明 =

Contact Form 7 のフォームから「資料請求」を受け付け、ホワイトペーパーなどの資料を「ダウンロード」できるリンクをメールで送るプラグインです。送るのは「期限つきリンク」で、期限が過ぎると開けません。だれがどの資料を請求したかは、請求の一覧で見られます。日本語の画面を同梱しています。

= About the author =

Made by [Miraqceed](https://miraqceed.com/).

== Installation ==

1. Install and activate Contact Form 7.
2. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen, and activate it.
3. Go to Document Requests > Add New Document, enter a title, upload a file and choose how many days the link stays valid.
4. Edit your Contact Form 7 form. In the "Document download" tab, turn on "Send documents from this form", optionally choose a default document, and tell the plugin which form fields hold the company, name and email.
5. In the form's Mail (2) tab, turn Mail (2) on, set the recipient to the email field, and put `[download_link]` (and, if you like, `[download_expires]`) in the message body.
6. Send a test submission. Requests appear under Document Requests > Requests.

== Frequently Asked Questions ==

= How do I count requests in Google Tag Manager? =

After a form linked to a document is sent successfully, the plugin pushes this to `dataLayer`:

`{ event: 'material_request', material_name: '<document title>' }`

In Google Tag Manager, create a Custom Event trigger named `material_request` and attach your GA4 or advertising tag to it. The plugin does not load any tracking script itself.

= How do I offer several documents with one form? =

Set up the form once, then add a shortcode per document.

**One time, on the form**

1. Edit the Contact Form 7 form. In the "Document download" tab, turn on "Send documents from this form".
2. Optionally choose a "Default document". It is sent when the page does not name a document.
3. In Mail (2), write the message with the mail-tags below, so the parts that differ per document are filled in automatically, for example `[document_title]`, `[document_note]` and `[download_link]`.

**For each document**

1. Go to Document Requests > Add New Document and add the document. Write its own text in "Text to insert in the mail (optional)"; it goes where you write `[document_note]`.
2. Save. The document screen shows "Shortcode to paste on the page", for example `[contact-form-7 id="123" title="Request" document="k7q2m9xa4tw3"]`. Copy it.
3. Paste the shortcode on a page. The form on that page sends that document.

Mail-tags:

* `[download_link]` — the time-limited download link (Mail (2) only)
* `[download_expires]` — when the link expires (Mail (2) only)
* `[document_title]` — the document title (Mail and Mail (2))
* `[document_note]` — the text you wrote for the document (Mail and Mail (2))
* `[document_page]` — the page where people can ask again: the document's "Request-again page URL", or, when it is empty, the page where the form was filled in (Mail and Mail (2))

= Where does the "Request the document again" button lead? =

When a download link has expired, the page that opens shows a "Request the document again" button.

* If the document's "Request-again page URL" is set, the button leads there.
* If it is empty (the usual case), the button leads back to the page where the person filled in the form.

The button is not shown when that page is no longer published (draft, private, trashed or deleted), when the form was placed outside the page content (for example in a widget or a theme template), so the page could not be recorded, or for requests made before version 0.3.2, which did not record the page. The `[document_page]` mail-tag uses the same page.

= Are there hooks I can use? =

Yes.

`do_action( 'gdlinks_request_created', int $id, array $request )` runs after a request is saved.

`do_action( 'gdlinks_downloaded', int $id, array $request )` runs when a download starts.

`$id` is the request ID and `$request` is the stored row.

= How are the files protected? =

Files are stored in `wp-content/uploads/gdlinks-private/`. On Apache the plugin writes an `.htaccess` that denies direct access. On nginx you need to add the rule yourself:

`location ^~ /wp-content/uploads/gdlinks-private/ { deny all; }`

The Settings screen shows whether the folder can be opened from outside.

= What data is stored, and for how long? =

For each request the plugin stores the date, the document, the company, name and email you collected, the other fields submitted with the form, the page the form was on, the expiry date, and when and how often the link was used. The link itself is stored only as a hash. Records are deleted automatically after the retention period (365 days by default; change it under Settings). Requests are included in the WordPress personal data export and erase tools, and a suggested privacy policy text is added.

= The email with the link does not arrive. =

Check these in order:

* Mail (2) of the form is turned on, and its message body contains `[download_link]`. If not, the form's "Document download" tab shows a warning.
* The recipient of Mail (2) is the form's email field, for example `[your-email]`.
* Your site can send email at all: does the other mail of Contact Form 7 (Mail) arrive? If not, set up sending, for example with an SMTP plugin.

= How long does the link stay valid? =

Each document has its own "Days the link stays valid": from 1 to 365 days, 7 by default. When the link has expired, the page that opens from it says so and shows a "Request the document again" button (the question above explains where the button leads).

= Does it work without Contact Form 7? =

No. Contact Form 7 must be active.

== Screenshots ==

1. The document screen: upload the file, choose how many days the link stays valid, and copy the shortcode for your page.
2. The "Document download" tab of a Contact Form 7 form: turn on sending documents and choose the company, name and email fields.
3. The form on your page. Each document has its own shortcode, so one form can send many documents.
4. The email (Mail (2)) people receive, with a time-limited download link.
5. The page that opens from the link. One click starts the download.
6. After the link expires: a button to request the document again, leading to the page set on the document or to the page with the form.
7. The list of requests, with a filter by document and CSV export.
8. Settings: how long request records are kept, and a check that the file folder is protected.

== External services ==

This plugin does not contact any third-party service and sends no data to its author. The only network request it makes is a request to your own site's URL, from the admin screens, to check whether the private file folder can be opened from outside. Links to the author's website in the admin screens are plain links; nothing is sent unless you click them.

== Changelog ==

= 0.3.5 =
* The notice shown when Contact Form 7 is missing now appears only on the Plugins screen, and only to users who can activate plugins.
* The author's line in the About section of the Settings screen is shorter.

Changes in earlier versions are in changelog.txt.

== Upgrade Notice ==

= 0.3.5 =
Fewer admin notices. No changes to how it works.
