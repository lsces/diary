# Diary - User Manual

The diary shows and edits the entries in your Radicale calendar, the same calendar Thunderbird and your phone use.
Radicale stays the one master copy: the diary reads it, and every change you make here is written straight back to it,
so the other applications see it on their next sync.

## Where things are

| What | Where |
|---|---|
| List of entries, with search | `Diary` in the menu (`diary/index.php`) |
| Calendar (month, week, week list, day) | `Calendar` in the diary menu, or the "Calendar view" link on the list |
| One entry | click its title in the list, the calendar or the Upcoming box |
| Add an entry | "Add an entry" in the menu or on the list page, or the link on the calendar's day view (it fills in the date) |
| Upcoming box | a module for a side column or the front page: Layout > Assign Modules > Upcoming |

You need the permission to view the diary to see entries, and the update permission to add, change or delete them.

## The list

Shows the entries for a From and To window (default: the last week and the next ninety days) with a text search on
title, place and notes. All-day entries show as dates. A small clock marks an entry that has a reminder.

## The calendar

Month, week, week list and day views. In the month view only the time and title show, to keep a cell short; the
other views add the end time and place. An entry that runs over several days appears on each of them. In the day
view an all-day entry sits in the first hour slot, because the grid has no all-day row. The "Show health data" box
puts the health day summaries over the diary. Links that enter the calendar from elsewhere open on the current
month; moving around inside it keeps your place.

## Adding and editing an entry

| Field | Notes |
|---|---|
| Title | required |
| All day | ticked: dates only; "Ends" is then the last day, inclusive |
| Starts / Ends | UK time. An end left empty is one hour after the start |
| Where | free text, shown on the phone as the location |
| Notes | free text, line breaks kept |
| Reminders | any number (up to eight): "N minutes, hours, days or weeks before the start"; `0` is at the start. Leave a row blank for none. The phone shows each one |

**Duplicate** on an entry's page opens a new entry with the same details; pick its date and save. The original is not
touched. This is the way to make the next occurrence of something whose day is not a fixed offset.

**Delete** (on the edit page) asks first and removes the entry from the calendar.

### If someone else changed it

The form remembers the version of the entry it was opened on. If the entry was changed elsewhere (Thunderbird, the
phone) before you saved, the save is refused with "changed elsewhere" and nothing is overwritten. Reload the entry,
look at the current version and make your change again.

### What the diary will not edit

Entries that repeat (a repeat rule, extra dates, or exceptions to a series) and tasks are shown, but edited in the
calendar application. Everything else on an entry that the form does not show (attendees, links, other applications'
own settings) is kept exactly as it was when you save a change here. The grid of handled calendar elements is in
`DEVELOPER.md`.

## Times and time zones

Everything is shown in UK time (the Isle of Man keeps the same time). An entry created here is stored in universal
time, which every calendar application shows correctly. An entry made elsewhere in a named zone keeps that zone when
edited here. All-day entries are plain dates and never shift.

## The Upcoming box

Lists the next entries from today: date and time, the title as a link, and the place on a second line. Entries
already under way stay listed until they end; cancelled entries are left out. Settings (Assign Modules): the module
parameter `days=14` sets how far ahead to look (at most 365); the row count is the most entries shown (default 10).
