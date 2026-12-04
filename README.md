# diary

Events and tasks for a bitweaver site, with a Radicale (CalDAV) server as the master copy. Descended from
`bitweaver/events` (history kept); the old model - its own tables, a repeat-expansion table, invites - is gone.

## State

Reads and edits a Radicale (CalDAV) calendar; Radicale stays the master and nothing about an event is stored in the
database. See `MANUAL.md` for use and `DEVELOPER.md` for the design and the grid of calendar elements handled.

- List with a From/To window and search (`index.php`), one entry (`view.php`), add / edit / duplicate / delete with a
  conditional update so a change made elsewhere is never overwritten (`edit.php`).
- Calendar views (month, week, week list, day) through the calendar package's virtual-content-type hook, with an
  optional health layer; an "Upcoming" module for a side column or front page.
- Source: Radicale over CalDAV (`DIARY_CALDAV_URL`/`_USER`/`_PASSWORD` in the site config) or, without a password, a
  read-only directory of `.ics` files.

## Plan

1. Extras linked to an entry (contacts, mapper places), written into the entry's own `ATTENDEE`, `LOCATION`, `GEO` and
   `URL` where other applications can show them, with a liberty object only for what iCalendar cannot hold.
2. Repeating entries.
3. Tasks (`VTODO`).
