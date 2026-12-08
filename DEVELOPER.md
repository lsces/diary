# Diary - Developer Reference

How the package is built. For use see `MANUAL.md`.

## Principle

Radicale (CalDAV) is the only master of an entry. Nothing about an event is copied into the database; there are no
tables. Reading fetches the collection (cached by its change tag); writing patches the entry's own iCalendar text and
sends it back with a conditional request. Anything the code does not understand is carried through untouched.

## Files

| File | Role |
|---|---|
| `includes/bit_setup_inc.php`, `admin/schema_inc.php` | registration, menu, permissions `p_diary_view` / `p_diary_update` / `p_diary_admin` |
| `includes/classes/DiarySource.php` | interface: `isAvailable`, `isWritable`, `all`, `get`, `lastModified` |
| `includes/classes/DiaryCalDavSource.php` | Radicale over HTTP: change-tag cache, `get`, `save`, `delete` |
| `includes/classes/DiaryDirSource.php` | read-only source over a directory of `.ics` files; `configured()` picks the source, `useSource()` overrides it (tests) |
| `includes/classes/DiaryIcs.php` | RFC 5545 reader: entries and reminders to arrays; `isSimple()` |
| `includes/classes/DiaryIcsWriter.php` | `create()` and `patch()`: iCalendar text out |
| `includes/classes/DiaryForm.php` | form values to and from an entry; validation; reminder units |
| `includes/classes/DiaryEntry.php` | virtual calendar content type `diaryentry`: tiles for `calendar/package_page.php?pkg=diary` |
| `index.php`, `view.php`, `edit.php` | list, one entry, add/edit/duplicate/delete |
| `modules/mod_upcoming.*` | the Upcoming module |

## Configuration

Set in the site's `config_inc.php`, beside the database login (not in the database, not in git for a public package):
`DIARY_CALDAV_URL` (the collection URL), `DIARY_CALDAV_USER`, `DIARY_CALDAV_PASSWORD`. With no password the source falls
back to the directory reader (`diary_source_dir` config, default `STORAGE_PKG_PATH/diary/calendar/`), which is read-only.
The cache is `STORAGE_PKG_PATH/diary/caldav-cache.json`; it is refetched when the collection's `getctag` changes, used
as it is if the server cannot be reached, and deleted after every write.

## Writes

- Create: `PUT <collection>/<uid>.ics` with `If-None-Match: *`. Edit: `PUT` with `If-Match: "<etag>"`. Delete: `DELETE`
  with `If-Match`. 412 or 409 is a conflict, reported to the user and never retried.
- The edit form carries the etag it was opened on (`etag` hidden field) and `edit.php` uses that, not the freshly read
  one, so a change made elsewhere in between is refused rather than overwritten. A POST without it is rejected.
- Forms are CSRF-checked with the site ticket (`tk`).
- Radicale re-serialises on storage (property order, `-P1W` becomes `-P7D`); the meaning is unchanged. Do not compare
  stored text with what was sent.

## Times

Stored and compared as UTC epoch seconds. A TZID is resolved with PHP's zone data; `Z` is UTC; a floating time takes
Europe/London; `VALUE=DATE` is a calendar date at 00:00 UTC with `end` exclusive (the day after, as RFC 5545). An edit
keeps a timed entry's TZID if it had a known one, otherwise writes UTC. Dates before 1970 are not supported by the zone
data.

## Calendar element handling

Key: **read** = parsed and shown; **write** = set from the form on create/edit; **kept** = left byte-for-byte as it was
when an entry is edited; **-** = not used. "Edit" only applies to a file holding exactly one VEVENT with no
`RRULE`/`RDATE`/`EXDATE`/`RECURRENCE-ID` inside it (`DiaryIcs::isSimple()`); any other file is view-only.

### Components

| Component | List / calendar / Upcoming | Edit | Notes |
|---|---|---|---|
| `VCALENDAR` | - | kept | wrapper; `PRODID` and `VERSION` kept; a new entry gets `PRODID:-//diary//Bitweaver//EN` |
| `VEVENT` | read | write | tiles in the calendar views; first VEVENT of the file is the one patched |
| `VTODO` | read (list only) | not edited | shown in the list as a task; not in the calendar views or Upcoming |
| `VTIMEZONE` | not read (zones come from PHP) | kept | its own `RRULE` lines are ignored by `isSimple()` |
| `VALARM` | read | write (see below) | |
| `VJOURNAL`, `VFREEBUSY` | - | kept | not listed |

### VEVENT properties

| Property | Read | Write on edit | New entry | Notes |
|---|---|---|---|---|
| `UID` | read | kept | generated (v4) | the key for `view.php?uid=` and the file name `<uid>.ics` |
| `SUMMARY` | read | write | write | title |
| `DESCRIPTION` | read | write | write | "Notes"; omitted when empty |
| `LOCATION` | read | write | write | "Where"; omitted when empty |
| `DTSTART` | read | write | write | TZID, `Z`, floating and `VALUE=DATE` read; written as TZID (existing zone), `Z`, or `VALUE=DATE` |
| `DTEND` | read | write | write | all-day end is exclusive; `DUE` is read as the end of a task |
| `DURATION` | read (end = start + duration) | replaced by `DTEND` | - | |
| `STATUS` | read | kept | - | `CANCELLED` is labelled in lists and tiles and left out of Upcoming |
| `CATEGORIES` | read | kept | - | not shown yet |
| `RRULE` | read (flags the entry as repeating) | not edited | - | repeats are not expanded; only the first occurrence shows |
| `RDATE`, `EXDATE`, `RECURRENCE-ID` | - | not edited | - | make the file view-only |
| `DTSTAMP`, `LAST-MODIFIED` | - | write (now) | write | |
| `SEQUENCE` | - | write (+1) | `0` | |
| `CREATED` | - | kept | write | |
| `ATTENDEE`, `ORGANIZER` | - | kept | - | planned: the "with whom" link |
| `URL`, `GEO` | - | kept | - | planned: the "where" link to the mapper |
| `ATTACH`, `CLASS`, `PRIORITY`, `TRANSP`, `COMMENT`, `X-*` | - | kept | - | other applications' own data |

### VALARM (reminders)

| Element | Handling |
|---|---|
| `ACTION:DISPLAY` with a `TRIGGER` of a negative duration before the start (`-PT15M`, `-P1D`, `-P1W`, `PT0S`), no `REPEAT` | read, shown in the form, replaced from the form's reminder rows on edit. Written as `ACTION:DISPLAY`, `TRIGGER`, `DESCRIPTION` (the title). Triggers are written as the shortest exact duration (`-P1W`, `-P1D`, `-PT2H`, `-PT45M`, `PT0S`) |
| Any other alarm: `ACTION:AUDIO` or `EMAIL`, a `REPEAT`/`DURATION`, a trigger at an absolute time (`VALUE=DATE-TIME`), `RELATED=END`, or after the start | read (the raw trigger is shown), **kept** untouched on edit |
| Alarm count | the list marks an entry that has any; a form edit can hold at most eight rows |

## Tests

There is no suite in the repo. The write path was checked against a throwaway Radicale of the same version as the
server (a Python venv, its own port and htpasswd, a scratch collection, never the live one): create, edit, stale-etag
conflict, preservation of foreign properties and alarms, all-day and Unicode round trips, delete. `DiaryDirSource::useSource()`
lets a throwaway page point the page code at that scratch collection.

## Planned

A local liberty object per entry holding only what iCalendar cannot (contact and mapper links), keyed by UID and written
into `ATTENDEE`, `LOCATION`, `GEO` and `URL` where the phone can show them; repeats; tasks (`VTODO`) with their own
calendar and edit page; dates before 1970 in a zone with daylight saving.
