=== Kenvo Calendar Booking ===
Contributors: kenils
Tags: booking, appointment, calendar, google calendar, scheduling
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let visitors book appointments from an availability calendar, with weekly hours, days off and optional Google Calendar sync.

== Description ==

Kenvo Calendar Booking lets visitors pick an open date and time on your site and book a meeting with you, without leaving the page.

**Features**

* Booking calendar block for the block editor, plus a `[kenvo_booking]` shortcode for any other editor or page builder.
* Weekly hours per day, meeting length, buffer between meetings, minimum notice and how far ahead people can book.
* Days off that block whole dates.
* Optional Google Calendar sync:
  * Busy times in your Google Calendar are hidden from visitors.
  * Each booking is added to your calendar, and the visitor can be added as a guest.
  * Each booking can get its own Google Meet link, shown to the visitor and in your bookings list.
  * Days off are added as all-day events.
* Times are shown in each visitor's own timezone, and they can pick another one.
* Confirmation and cancellation emails, with a secure cancel link and a calendar file (.ics) for visitors.
* Bookings screen with Upcoming, Past and Cancelled views, search and one-click cancellation.
* Works with the WordPress privacy tools (export and erase personal data) and adds suggested privacy policy text.
* Lightweight: no jQuery and no external libraries on the front end.

**Developer hooks**

Actions:

* `kenvo_cb_loaded` – the plugin has booted and its classes are available.
* `kenvo_cb_booking_created` ( `$booking` ) – a booking was saved. Check `$booking->status`; it may be awaiting payment.
* `kenvo_cb_booking_cancelled` ( `$booking`, `$by` ) – a booking was cancelled by `customer`, `admin` or `system`.
* `kenvo_cb_booking_status_changed` ( `$booking`, `$old`, `$new` ) – the status of an existing booking changed.
* `kenvo_cb_admin_menu` ( `$parent_slug` ) – the admin menu is registered; add submenus here.
* `kenvo_cb_bookings_table_filters` ( `$which` ) – add filter controls to the bookings list. `$which` is `top` or `bottom`.
* `kenvo_cb_rest_init` ( `$namespace` ) – the REST routes are registered; add routes here.

Filters:

* `kenvo_cb_meeting_types` ( `$types` ) – the list of meeting types.
* `kenvo_cb_form_fields` ( `$fields`, `$meeting_type` ) – the booking form fields. Supported types: text, email, tel, textarea, select and checkbox.
* `kenvo_cb_pre_create_booking` ( `null`, `$data`, `$request` ) – return a `WP_Error` to refuse a booking, or an array to set its `status` and add data such as `redirect_url` to the response.
* `kenvo_cb_slots` ( `$slots`, `$date`, `$meeting_type` ) – the open times for a date.
* `kenvo_cb_frontend_config` ( `$config` ) – the configuration passed to the booking widget. Set `price_label` on an entry of `types` to show a price next to the length of that meeting type.
* `kenvo_cb_google_event` ( `$event`, `$booking` ) – the Google Calendar event before it is created.
* `kenvo_cb_email` ( `$email` ) – an email before it is sent.
* `kenvo_cb_attach_ics` ( `$attach`, `$booking` ) – whether to attach the calendar file to the visitor's confirmation email.
* `kenvo_cb_bookings_query_args` ( `$args` ) – the query arguments of the bookings list, including `meeting_type_id`.
* `kenvo_cb_bookings_query_clauses` ( `$clauses`, `$args` ) – the conditions of the bookings list query, as `where` (SQL with placeholders) and `params` (their values, in the same order).
* `kenvo_cb_bookings_columns` ( `$columns` ) – the columns of the bookings list.
* `kenvo_cb_bookings_column_content` ( `$content`, `$column_name`, `$booking` ) – the escaped HTML of a column added with `kenvo_cb_bookings_columns`.
* `kenvo_cb_booking_row_actions` ( `$actions`, `$booking` ) – the links under a booking's date.
* `kenvo_cb_admin_header_links` ( `$links` ) – the links in the admin header bar, as page slug => `label` and `url`.
* `kenvo_cb_rate_limit` ( `$limit` ) – the maximum booking attempts per IP address per 10 minutes.

Each hook is documented in full where it is called in the source code.

== Installation ==

1. Upload the `kenvo-calendar-booking` folder to `/wp-content/plugins/`, or install it from **Plugins → Add New**.
2. Activate the plugin.
3. Go to **Kenvo Booking → Settings** and set your weekly hours and meeting length.
4. Add the **Kenvo Booking Calendar** block to a page, or use the shortcode `[kenvo_booking title="Book a call"]`.

**Connecting Google Calendar (optional)**

1. In the [Google Cloud Console](https://console.cloud.google.com/), create a project and enable the **Google Calendar API**.
2. Configure the OAuth consent screen, then create an **OAuth client ID** of type *Web application*.
3. Copy the **Authorized redirect URI** from **Kenvo Booking → Settings → Google Calendar** into the OAuth client.
4. Paste the Client ID and Client Secret into the plugin settings and save.
5. Click **Connect Google Calendar** and approve access.

== Frequently Asked Questions ==

= Do I need a Google account? =

No. The plugin works on its own. Google Calendar sync is optional.

= Which timezone are my hours in? =

Your site timezone, set in **Settings → General**. Visitors see times converted to their own timezone.

= Can I change the colors of the booking calendar? =

Yes. The block has text, background and accent color settings. You can also set the CSS variables `--kenvo-cb-accent`, `--kenvo-cb-radius` and `--kenvo-cb-font` on `.kenvo-cb-booking` in your theme. The font comes from your theme by default.

= Can two people book the same time? =

No. The slot is checked again on the server right before a booking is saved, so a time that was just taken is refused.

= Where is my data stored? =

Bookings, days off and meeting types are stored in database tables on your own site. Nothing is sent anywhere except to Google, and only if you connect Google Calendar.

= What happens when I delete the plugin? =

Your data is kept unless you tick **Delete all data on uninstall** under **Kenvo Booking → Settings → Advanced** first.

== External services ==

This plugin can connect to the **Google Calendar API**, provided by Google LLC. The connection is off until the site administrator enters their own Google OAuth Client ID and Client Secret and clicks **Connect Google Calendar**.

When connected, the plugin sends data to Google:

* **When an administrator connects or disconnects**: the OAuth authorization code or token is sent to `oauth2.googleapis.com` to obtain or revoke access.
* **When visitors view available times**: the date range being viewed is sent to the Google Calendar free/busy endpoint, to hide times when the administrator is busy. No visitor data is sent.
* **When a visitor books**: the booking time, the visitor's name, email address, phone number (if given) and notes are sent to create an event in the administrator's calendar. If "Add the visitor as a guest" is on, Google emails the visitor an invitation. If "Add a Google Meet link" is on, Google is also asked to create a Meet link for the event.
* **When a booking is cancelled or a day off is added or removed**: the related event is created or deleted.

Google Terms of Service: https://policies.google.com/terms
Google Privacy Policy: https://policies.google.com/privacy
Google APIs Terms of Service: https://developers.google.com/terms

== Screenshots ==

1. Visitors choose a date from the booking calendar.
2. Available times, shown in the visitor's timezone.
3. The booking details form.
4. Booking confirmation.

== Changelog ==

= 1.1.1 =
* Fixed: the live preview on the Settings page now shows weekday names and real dates under the right weekdays.
* Fixed: two visitors who submitted the same time at the same moment could both get it. Only the first booking is now saved, and the other visitor is asked to pick another time.
* Fixed: searching from a later page of the bookings list could show an empty list.
* Fixed: the cancel button on the email cancellation page did nothing.
* New: hooks for developers to add filters to the bookings list and links to the admin header, listed under "Developer hooks".
* New: hooks for developers to add columns, query conditions and row actions to the bookings list, listed under "Developer hooks".
* New: the booking widget can show a price next to the length of a meeting type, for add-ons that set one.

= 1.1.0 =
* Redesigned booking widget and admin screens.
* New settings design and Kenvo branding in the admin.
* New: Google Meet links for bookings when Google Calendar is connected, shown in emails, on the confirmation screen and in the bookings list. On by default; turn it off under Kenvo Booking → Settings.
* New: a calendar file (.ics) is attached to the visitor's confirmation email, unless Google Calendar has already sent them an invitation.
* New: meeting types in the database, block, shortcode and REST API. Your existing booking rules become the default type.
* New: more hooks for developers, listed under "Developer hooks".
* Fixed: settings could not be saved while Google Calendar was connected.
* Fixed: confirmation emails used the site timezone for visitors whose browser reports an older timezone name, such as Asia/Calcutta.
* Fixed: the booking calendar did not load on sites using plain permalinks.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.1.0 =
Adds Google Meet links and calendar file attachments. Your bookings and settings are kept. If Google Calendar is connected, new bookings get a Meet link unless you turn it off.

= 1.0.0 =
Initial release.
