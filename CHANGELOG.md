# Changelog

All notable changes to this module are documented in this file.

## [1.3.0] - 2026-12-28

The revocation button in the shop footer is no longer hidden. Revocations are now saved and listed in the back office, so a failed e-mail does not lose them, and customers are told when their confirmation could not be sent.

### Added
- Stored revocations, listed under Orders > Revocations with search, resend, delete and delete all.
- Configurable retention period for stored revocations (default 12 months).
- Limits of 10 revocations per hour per IP address (IPv6: per /64 network) and 3 per hour per e-mail address.

### Changed
- The 90 second pause applies only to the same order reference with the same e-mail address.
- The merchant mail is written in the shop's default language and can be answered to the customer.
- Names with digits, brackets and other punctuation are accepted.
- Text mail templates use the new `*_txt` variables.
- Uninstalling or resetting the module keeps the stored revocations.
- Building the package needs a globally installed Phing.
- The English merchant mail says "Email address" instead of "E-Mail-Address".

### Fixed
- The footer button was invisible in most views.
- A longer button label could run past the screen edge at tablet and small desktop widths.
- Failed or disabled e-mails were reported as success, and the revocation was lost.
- Fast or cookieless submissions were dropped although success was shown.
- Array input caused a server error; input lengths are now limited.
- The text part of the mails showed HTML entities and tags.
- The form page had no title, an empty heading and a duplicate element ID.
- The success message could be opened by its address.
- The form accepted submissions by GET.
- "phing package" failed with the Phing inside the module.
- Typo in the German confirmation mail, wrong license and an unused requirement in composer.json.
