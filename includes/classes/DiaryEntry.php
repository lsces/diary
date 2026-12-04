<?php
/**
 * The diary's calendar entries as the calendar package sees them: a "virtual" content type, the same opt-in the
 * Food package uses for its day tiles. The calendar asks a registered type whose class declares its own static
 * getContentList() for its records directly, so nothing has to be stored in liberty_content - the entries are
 * read from the diary source (a directory of .ics files today, Radicale over CalDAV later) on each request.
 *
 * One calendar item per entry per day it covers. getContentList() returns what Calendar::getList() itself
 * produces: [ day bucket => [ item, ... ] ], the bucket being gmmktime(0,0,0) of the local calendar date.
 * Each item carries its own cell_html (time and title, linked to the diary list for that day); the end time and
 * place sit in a .calitem-detail span, which calendar's month view hides so a month cell stays short.
 *
 * Times: an entry's UTC instant is shown in the display zone through BitDate, the same conversion the calendar
 * grid uses. 'timestamp' is the naive local-labelled instant the day view compares with its hour slots and
 * 'timestamp_utc' the real instant (see kernel/DATETIME.md). An all-day entry is a date, never shifted; in day
 * view an entry earlier than the first visible hour (all-day ones, always) is placed in that first slot, since
 * the grid has no all-day row and would otherwise drop it.
 *
 * @package diary
 */

namespace Bitweaver\Diary;

use Bitweaver\KernelTools;

class DiaryEntry {

	public const CONTENT_TYPE_GUID = 'diaryentry';

	/** Idempotent: a cheap no-op once the type is in liberty_content_types (see FoodDay::register()). */
	public static function register(): void {
		global $gLibertySystem;
		$gLibertySystem->registerContentType(
			self::CONTENT_TYPE_GUID, [
				'content_type_guid'   => self::CONTENT_TYPE_GUID,
				'content_name'        => 'Diary entry',
				'content_name_plural' => 'Diary entries',
				'handler_class'       => 'DiaryEntry',
				'handler_package'     => 'diary',
				'handler_file'        => 'DiaryEntry.php',
				'maintainer_url'      => 'https://www.bitweaver.org',
			],
		);
	}

	/**
	 * @param  array $pListHash  time_limit_start / time_limit_stop (real UTC bounds of the grid) and view_mode, as
	 *                           Calendar::getEvents() supplies them
	 * @return array<int,array<int,array<string,mixed>>>
	 */
	public static function getContentList( array $pListHash ): array {
		global $gBitSystem, $gBitUser;
		self::register();

		$startUtc = (int)( $pListHash['time_limit_start'] ?? 0 );
		$stopUtc  = (int)( $pListHash['time_limit_stop'] ?? 0 );
		if( !$startUtc || !$stopUtc || !$gBitUser->hasPermission( 'p_diary_view' ) ) {
			return [];
		}
		$date = $gBitSystem->mServerTimestamp;
		$dayView = ( $pListHash['view_mode'] ?? '' ) === 'day';
		$firstHour = (int)( $gBitUser->mPrefs['calendar_day_start'] ?? $gBitSystem->getConfig( 'calendar_day_start', 0 ) );

		// Local-labelled day numbers (gmmktime of the local date) bounding the grid.
		$firstDay = self::dayStart( $date->getDisplayDateFromUTC( $startUtc ) );
		$lastDay  = self::dayStart( $date->getDisplayDateFromUTC( $stopUtc - 1 ) );

		$ret = [];
		foreach( DiaryDirSource::configured()->all( 'Europe/London' ) as $e ) {
			if( $e['start'] === null || $e['type'] !== 'VEVENT' ) {
				continue;
			}
			if( $e['allday'] ) {
				$entryFirst = $e['start'];                                   // already the date at 00:00, labelled as UTC
				$entryLast  = self::dayStart( max( $e['start'], ( $e['end'] ?? $e['start'] + 86400 ) - 1 ) );
				$localStart = null;
			} else {
				$localStart = $date->getDisplayDateFromUTC( $e['start'] );
				$localEnd   = $date->getDisplayDateFromUTC( ( $e['end'] !== null && $e['end'] > $e['start'] ) ? $e['end'] - 1 : $e['start'] );
				$entryFirst = self::dayStart( $localStart );
				$entryLast  = self::dayStart( $localEnd );
			}
			if( $entryLast < $firstDay || $entryFirst > $lastDay ) {
				continue;
			}
			$contentId = -( crc32( $e['uid'] !== '' ? $e['uid'] : $e['file'] ) & 0x7fffffff );
			for( $day = max( $entryFirst, $firstDay ); $day <= min( $entryLast, $lastDay ); $day += 86400 ) {
				$ret[$day][] = self::buildItem( $e, $day, $entryFirst, $localStart, $contentId, $dayView, $firstHour );
			}
		}
		return $ret;
	}

	/** gmmktime(0,0,0) of the calendar date a local-labelled instant falls on. */
	private static function dayStart( int $pLocalLabelled ): int {
		return gmmktime( 0, 0, 0, (int)gmdate( 'n', $pLocalLabelled ), (int)gmdate( 'j', $pLocalLabelled ), (int)gmdate( 'Y', $pLocalLabelled ) );
	}

	/**
	 * @param array<string,mixed> $e            the parsed entry
	 * @param int                 $pDay         the day bucket this item goes in
	 * @param int                 $pEntryFirst  the entry's first day bucket
	 * @param int|null            $pLocalStart  the entry's local-labelled start (null for all-day)
	 */
	private static function buildItem( array $e, int $pDay, int $pEntryFirst, ?int $pLocalStart, int $pContentId, bool $pDayView, int $pFirstHour ): array {
		global $gBitSystem;
		$date = $gBitSystem->mServerTimestamp;

		// Naive local-labelled instant for the day view's slot matching: the real start on the entry's first day,
		// midnight on a continuation day, and never before the first visible hour.
		$naive = ( $pLocalStart !== null && $pDay === $pEntryFirst ) ? $pLocalStart : $pDay;
		if( $pDayView && $naive < $pDay + $pFirstHour * 3600 ) {
			$naive = $pDay + $pFirstHour * 3600;
		}

		$iso = gmdate( 'Y-m-d', $pDay );
		$url = $e['uid'] !== '' ? DIARY_PKG_URL.'view.php?uid='.rawurlencode( $e['uid'] ) : DIARY_PKG_URL.'index.php?from='.$iso.'&to='.$iso;
		$title = $e['summary'] !== '' ? $e['summary'] : KernelTools::tra( 'Untitled' );

		$time = '';
		$detail = [];
		if( !$e['allday'] && $pLocalStart !== null && $pDay === $pEntryFirst ) {
			$time = gmdate( 'H:i', $pLocalStart );
			if( $e['end'] !== null && $e['end'] > $e['start'] ) {
				$detail[] = '–'.gmdate( 'H:i', $date->getDisplayDateFromUTC( $e['end'] ) );
			}
		}
		if( $e['location'] !== '' ) {
			$detail[] = $e['location'];
		}
		if( $e['status'] === 'CANCELLED' ) {
			$detail[] = KernelTools::tra( 'cancelled' );
		}

		$body = ( $time !== '' ? '<span class="calitem-time">'.htmlspecialchars( $time ).'</span> ' : '' )
			.htmlspecialchars( $title )
			.( $detail ? '<span class="calitem-detail"> '.htmlspecialchars( implode( ' · ', $detail ) ).'</span>' : '' );

		return [
			'content_id'        => $pContentId,
			'content_type_guid' => self::CONTENT_TYPE_GUID,
			'title'             => $title,
			'event_time'        => $naive,
			'timestamp'         => $naive,
			'timestamp_utc'     => $date->getUTCFromDisplayDate( $naive ),
			'created'           => $naive,
			'last_modified'     => $naive,
			'no_cache'          => true,
			'display_url'       => $url,
			'cell_html'         => '<div class="caldiaryentry"><a href="'.htmlspecialchars( $url ).'">'.$body.'</a></div>',
		];
	}
}
