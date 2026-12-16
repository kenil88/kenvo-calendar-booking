=== Kenvo Calendar Booking ===
Contributors: kenils
Tags: booking, appointment, calendar, google calendar, scheduling
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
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
  * Days off are added as all-day events.
* Times are shown in each visitor's own timezone.
* Confirmation and cancellation emails, with a secure cancel link for visitors.
* Bookings screen with Upcoming, Past and Cancelled views, search and one-click cancellation.
* Works with the WordPress privacy tools (export and erase personal data) and adds suggested privacy policy text.
* Lightweight: no jQuery and no external libraries on the front end.

**Developer hooks**

* `kenvo_cb_booking_created` (action), `kenvo_cb_booking_cancelled` (action)
* `kenvo_cb_slots`, `kenvo_cb_google_event`, `kenvo_cb_email`, `kenvo_cb_rate_limit` (filters)

== Installation ==

1. Upload the `kenvo-calendar-booking` folder to `/wp-content/plugins/`, or install it from **Plugins → Add New**.
2. Activate the plugin.
3. Go to **Kenvo Booking → Settings** and set your weekly hours and meeting length.
4. Add the **Kenvo Booking Calendar** block to a page, or use the shortcode `[kenvo_booking title="Book a call"]`.

**Connecting Google Calendar (optional)**

1. In the [Google Cloud Console](https://console.cloud.google.com/), create a project and enable the **Google Calendar API**.
2. Configure the OAuth consent screen, then create an **OAuth client ID** of type *Web application*.
3. Copy the **Authorized redirect URI** from **Kenvo Booking → Settings** into the OAuth client.
4. Paste the Client ID and Client Secret into the plugin settings and save.
5. Click **Connect Google Calendar** and approve access.

== Frequently Asked Questions ==

= Do I need a Google account? =

No. The plugin works on its own. Google Calendar sync is optional.

= Which timezone are my hours in? =

Your site timezone, set in **Settings → General**. Visitors see times converted to their own timezone.

= Can two people book the same time? =

No. The slot is checked again on the server right before a booking is saved, so a time that was just taken is refused.

= Where is my data stored? =

Bookings and days off are stored in two database tables on your own site. Nothing is sent anywhere except to Google, and only if you connect Google Calendar.

= What happens when I delete the plugin? =

Your data is kept unless you tick **Delete all data on uninstall** under **Kenvo Booking → Settings → Advanced** first.

== External services ==

This plugin can connect to the **Google Calendar API**, provided by Google LLC. The connection is off until the site administrator enters their own Google OAuth Client ID and Client Secret and clicks **Connect Google Calendar**.

When connected, the plugin sends data to Google:

* **When an administrator connects or disconnects**: the OAuth authorization code or token is sent to `oauth2.googleapis.com` to obtain or revoke access.
* **When visitors view available times**: the date range being viewed is sent to the Google Calendar free/busy endpoint, to hide times when the administrator is busy. No visitor data is sent.
* **When a visitor books**: the booking time, the visitor's name, email address, phone number (if given) and notes are sent to create an event in the administrator's calendar. If "Add the visitor as a guest" is on, Google emails the visitor an invitation.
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

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
