=== Automaize Guestbook and Testimonials ===
Contributors:      automaize
Tags:              guestbook, testimonials, reviews, anti-spam, elementor
Requires at least: 6.2
Tested up to:      7.1
Requires PHP:      7.4
Stable tag:        1.2.1
License:           GPL-2.0-or-later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

A guestbook and testimonials plugin with moderation, anti-spam protection, image uploads, CSV and Gwolle-GB import, and an Elementor widget.

== Description ==

**Automaize Guestbook and Testimonials** lets visitors leave guestbook entries or testimonials on your site. You moderate, edit and reply to every entry from the WordPress admin.

**Key features:**

* Submission form and entry list via shortcode or Elementor widget
* Multiple independent guestbooks on one site (Guestbook ID)
* Moderation queue with Approve, Spam, Trash and bulk actions
* Admin replies shown below the entry on the frontend
* Optional image upload per entry (JPG, PNG, GIF, WebP – stored in the Media Library)
* Form builder: choose which fields are shown and which are required
* Anti-spam: honeypot field, form timeout, custom quiz question, keyword/IP/email blocklist
* Optional Akismet and Stop Forum Spam checks
* Optional login requirement and auto-approval
* Import from CSV or directly from Gwolle-GB
* Fully translatable

**Shortcode usage:**

`[automaize_guestbook]`

Optional attributes:

* `book_id` – which guestbook to show (default: 1)
* `per_page` – entries per page (default: 10)
* `view` – `both` (form and entries), `form` or `list` (default: `both`)

Example: `[automaize_guestbook book_id="2" per_page="5" view="list"]`

== Installation ==

1. Upload the `automaize-guestbook` folder to `/wp-content/plugins/`.
2. Activate the plugin via **Plugins › Installed Plugins**.
3. Configure the form and anti-spam options under **Guestbook › Settings**.
4. Add the shortcode `[automaize_guestbook]` to any page, or use the "Automaize Guestbook" Elementor widget.
5. Moderate new entries under **Guestbook › Entries**.

== Frequently Asked Questions ==

= Are new entries published immediately? =

No. By default, new entries wait for approval. You can enable **Auto-Approve Entries** under **Guestbook › Settings › General & Reading**. Entries flagged as spam are always held back.

= Can I run several guestbooks on one site? =

Yes. Use a different `book_id` per page, e.g. `[automaize_guestbook book_id="2"]`. In the admin you can move an entry to another guestbook by changing its Guestbook ID.

= How do I import entries from Gwolle-GB? =

Keep Gwolle-GB installed (it can be deactivated), then go to **Guestbook › Import** and click **Start Gwolle-GB Import**. Approved, pending, spam and trashed entries keep their status, and admin replies are imported too.

= Which CSV format does the import expect? =

A UTF-8 CSV with these header columns: `book_id, author_name, author_email, entry_content, entry_date, entry_status, image_url, admin_reply`. Images referenced in `image_url` are downloaded into the Media Library.

= My site runs behind a reverse proxy or CDN. Which IP address is stored? =

Only `REMOTE_ADDR` is trusted by default, because forwarded headers can be spoofed. If your proxy is trusted, return the real client IP through the `automaize_gb_user_ip` filter.

= Can I change the maximum image size? =

Yes, with the `automaize_gb_max_image_size` filter (in bytes, default 5 MB).

= Will deleting the plugin remove my entries? =

Yes. Deleting the plugin removes the entries table and all plugin settings. Uploaded images stay in the Media Library. Deactivating the plugin does not remove any data.

== External services ==

This plugin can optionally connect to the following third-party services. Both are disabled by default and only used after you enable them under **Guestbook › Settings › Anti-Spam**.

**Akismet** – used to check new guestbook entries for spam. Requires the Akismet plugin with a valid API key. When a visitor submits an entry, the entry's name, email, website, message, IP address, user agent and referring page are sent to Akismet.
Terms of service: https://akismet.com/tos/ – Privacy policy: https://automattic.com/privacy/

**Stop Forum Spam** – used to check whether the submitter's IP address or email address is a known spammer. When a visitor submits an entry, their IP address and email address are sent to api.stopforumspam.org.
Terms of use: https://www.stopforumspam.com/legal – Privacy policy: https://www.stopforumspam.com/privacy

== Screenshots ==

1. Guestbook form and entries on the frontend
2. Entry moderation in the admin
3. Form builder and anti-spam settings

== Changelog ==

= 1.2.1 =
* Fix: Creating the database table could fail on older MySQL versions; a failure is now reported in the admin instead of being ignored
* Fix: After submitting the form, visitors were sent to the home page instead of back to the guestbook
* Fix: Success and error messages were not shown after submitting the form
* Fix: PHP 8.1+ deprecation notices when saving entries and importing from Gwolle-GB
* Fix: Invalid HTML in the submission form
* Fix: Pagination did not work on a static front page or with several guestbooks on one page
* Fix: `per_page="0"` caused a fatal error
* Fix: Form input is kept after a failed submission instead of being lost
* Fix: Dates are now displayed in the site's timezone
* Security: Images are only uploaded after all spam checks have passed, so spam submissions no longer add files to the Media Library
* New: "Restore" and "Not Spam" actions for trashed and spam entries
* New: The dashboard widget lists the latest entries awaiting moderation (only for administrators)
* New: Admin search terms are kept when paging through results
* Frontend CSS and JavaScript are only loaded on pages that contain a guestbook
* Removed the "Nonce Validation" setting - submissions are always protected by a nonce
* Accessibility and translation improvements in the admin
* Database queries hardened; now requires WordPress 6.2 or later

= 1.2.0 =
* Fix: CSV import always rejected the uploaded file as an invalid type
* Fix: CSV import now converts UNIX timestamps, handles UTF-8 BOM headers and validates the entry status
* Fix: Apostrophes and quotes were saved with backslashes (e.g. "O\'Brien")
* Fix: "Required" setting for message and image fields was lost after saving the settings
* Fix: Enabling Akismet caused a fatal error on the frontend
* Fix: PHP warnings on submission when optional form fields were disabled
* Fix: Editing an entry that was marked as spam silently removed the spam flag
* Fix: Line breaks in messages and admin replies are now displayed
* Fix: Gwolle-GB import now uses the site's timezone for entry dates
* Fix: Removed a reference to a missing admin JavaScript file
* New: Akismet and Stop Forum Spam checks are now actually performed when enabled
* New: Blocklist also matches the submitter's IP address and website
* Security: Uploaded images are validated by content, limited in size and stored in the Media Library
* Security: The client IP is no longer taken from spoofable forwarding headers
* Security: The form timeout check can no longer be bypassed by omitting the timestamp field
* Deleting an entry permanently now also deletes its image
* Uninstalling the plugin removes its database table and settings

== Upgrade Notice ==

= 1.2.1 =
Visitors now return to the guestbook after submitting and see a confirmation. Also fixes front-page pagination and no longer stores images from spam submissions. Requires WordPress 6.2+.

= 1.2.0 =
Fixes the CSV import, several form and moderation bugs, and hardens image uploads and spam protection.
