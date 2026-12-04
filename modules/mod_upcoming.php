<?php
/**
 * Upcoming module: the next few diary entries, for a side column or the front page.
 *
 * Reads the same source as the calendar view. Parameters (module_params, "days=14"): days ahead to look,
 * default 14. The module's row count is the most entries shown, default 10. An entry already under way
 * (a multi-day one, or one earlier today) is listed until it ends; an all-day entry for today is listed.
 *
 * @package diary
 * @subpackage modules
 */

use Bitweaver\Diary\DiaryDirSource;

global $gBitSystem, $gBitSmarty, $gBitUser, $moduleParams;
$mp = is_object( $moduleParams ) ? (array)$moduleParams->value : (array)$moduleParams;

$upcoming = [];
if( $gBitSystem->isPackageActive( 'diary' ) && $gBitUser->hasPermission( 'p_diary_view' ) ) {
	$params = [];
	parse_str( (string)( $mp['module_params'] ?? '' ), $params );
	$days = max( 1, min( 365, (int)( $params['days'] ?? 14 ) ) );
	$max  = max( 1, (int)( $mp['module_rows'] ?? 10 ) );

	$tz    = new \DateTimeZone( 'Europe/London' );
	$now   = new \DateTimeImmutable( 'now', $tz );
	$today = $now->setTime( 0, 0 );
	$from  = $today->getTimestamp();
	$to    = $today->modify( '+'.$days.' days' )->getTimestamp();
	// all-day entries are dates labelled as UTC midnight, so compare them with the same calendar days
	$fromDate = gmmktime( 0, 0, 0, (int)$today->format( 'n' ), (int)$today->format( 'j' ), (int)$today->format( 'Y' ) );
	$toDate   = $fromDate + $days * 86400;
	$nowTs = $now->getTimestamp();

	foreach( DiaryDirSource::configured()->all( 'Europe/London' ) as $e ) {
		if( $e['start'] === null || $e['type'] !== 'VEVENT' || $e['status'] === 'CANCELLED' ) {
			continue;
		}
		if( $e['allday'] ) {
			$end = $e['end'] ?? $e['start'] + 86400;
			if( $end <= $fromDate || $e['start'] >= $toDate ) {
				continue;
			}
			$shown = max( $e['start'], $fromDate );          // a running multi-day entry is dated today
			$sortKey = $shown;
			$when = gmdate( 'D j M', $shown );
			$time = '';
		} else {
			$end = ( $e['end'] !== null && $e['end'] > $e['start'] ) ? $e['end'] : $e['start'];
			if( $end < $nowTs || $e['start'] >= $to ) {
				continue;                                     // finished, or beyond the window
			}
			$local = ( new \DateTimeImmutable( '@'.max( $e['start'], $from ) ) )->setTimezone( $tz );
			$when = $local->format( 'D j M' );
			$time = $e['start'] >= $from ? $local->format( 'H:i' ) : '';
			$sortKey = gmmktime( 0, 0, 0, (int)$local->format( 'n' ), (int)$local->format( 'j' ), (int)$local->format( 'Y' ) );
		}
		$iso = gmdate( 'Y-m-d', $sortKey );
		$upcoming[] = [
			'sort'     => $sortKey * 100000 + ( $e['allday'] ? 0 : (int)( $e['start'] % 86400 ) ),
			'when'     => $when,
			'time'     => $time,
			'title'    => $e['summary'] !== '' ? $e['summary'] : 'Untitled',
			'location' => $e['location'],
			'url'      => $e['uid'] !== '' ? DIARY_PKG_URL.'view.php?uid='.rawurlencode( $e['uid'] ) : DIARY_PKG_URL.'index.php?from='.$iso.'&to='.$iso,
			'today'    => $iso === $today->format( 'Y-m-d' ),
		];
	}
	usort( $upcoming, fn( $a, $b ) => $a['sort'] <=> $b['sort'] );
	$upcoming = array_slice( $upcoming, 0, $max );
}
$gBitSmarty->assign( 'diaryUpcoming', $upcoming );
