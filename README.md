# diary

Events and tasks for a bitweaver site, with a Radicale (CalDAV) server as the master copy. Descended from
`bitweaver/events` (history kept); the old model - its own tables, a repeat-expansion table, invites - is gone.

## State

Step 1, read-only: `index.php` lists the entries in a directory of `.ics` files (the layout of a Radicale
collection on disk, or a copy of one) for a From/To window, with a text search. Nothing is stored in the
database and nothing can be changed. The directory is `STORAGE_PKG_PATH/diary/calendar/` unless the
`diary_source_dir` config says otherwise.

- `includes/classes/DiaryIcs.php` - a small RFC 5545 reader: VEVENT and VTODO to arrays, times as UTC epoch
  seconds (a TZID is resolved against its IANA zone, `Z` is UTC, a floating time takes the default zone,
  an all-day entry is a calendar date and is never shifted into local time).
- `includes/classes/DiaryDirSource.php` - the directory reader.

Step 2, calendar view: `DiaryEntry` is a virtual content type (the opt-in the Food package's day tiles use):
the calendar package asks its static `getContentList()` for the entries in the visible range, so nothing is
stored in the database. `calendar/package_page.php?pkg=diary` shows them in month, week, weekly list and day
views; the end time and place are hidden in month view. An optional "Show health data" layer puts the health
day tiles over the diary. A multi-day entry shows on each day it covers; an all-day entry is placed in the first
slot of day view.

Module `mod_upcoming` (Layout > Assign Modules): the next entries from today, for a side column or the front page.
Parameter `days=14` sets how far ahead (at most 365), the module's row count the most entries (default 10);
entries already under way stay listed until they end.

## Plan

1. Read-only list (this step).
2. A CalDAV source beside the directory one, then add / edit / delete written through to Radicale first
   (conditional update on the entry's version tag), then a local liberty copy.
3. Events and tasks as liberty content with xref items - no tables of their own: WHEN (start and end as UTC,
   the zone name, all-day), ICS (the original text, UID and version tag, so an edit patches the entry and keeps
   the alarms and extras other clients write), WHERE and WITH (links to contacts), ALARM, NOTE.
4. Calendar display through the calendar package's existing day-cell hook; repeats; tasks (VTODO).
