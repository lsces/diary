<?php
/**
 * Diary front page - a read-only list of the calendar entries held in Radicale, step one of the diary package.
 * The entries come straight from a directory of .ics files (DiaryDirSource); nothing is stored in the database
 * yet and nothing can be changed here. Default window: the last week and the next ninety days.
 *
 * The window is taken in whole days of the display zone (Europe/London, which is also the Isle of Man's zone),
 * an entry is listed when any part of it falls in the window, and all-day entries show as dates, never as times.
 *
 * @package diary
 */

namespace Bitweaver\Diary;

use Bitweaver\KernelTools;

require_once '../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty, $gBitUser;

$gBitSystem->verifyPackage( 'diary' );
$gBitSystem->verifyPermission( 'p_diary_view' );

const DIARY_DISPLAY_TZ = 'Europe/London';

$tz = new \DateTimeZone( DIARY_DISPLAY_TZ );
$today = new \DateTimeImmutable( 'today', $tz );
$from = trim( $_REQUEST['from'] ?? '' );
$to   = trim( $_REQUEST['to'] ?? '' );
if( !preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
	$from = $today->modify( '-7 days' )->format( 'Y-m-d' );
}
if( !preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
	$to = $today->modify( '+90 days' )->format( 'Y-m-d' );
}
if( $from > $to ) {
	[ $from, $to ] = [ $to, $from ];
}
$q = trim( (string)( $_REQUEST['q'] ?? '' ) );

// [ fromTs, toTs ): midnight at the start of the first day up to midnight at the end of the last, in the display zone.
$fromTs = ( new \DateTimeImmutable( $from.' 00:00:00', $tz ) )->getTimestamp();
$toTs   = ( new \DateTimeImmutable( $to.' 00:00:00', $tz ) )->modify( '+1 day' )->getTimestamp();

$source = DiaryDirSource::configured();

$all = $source->all( DIARY_DISPLAY_TZ );
$entries = [];
foreach( $all as $e ) {
	if( $e['start'] === null ) {
		continue;
	}
	$end = $e['end'] ?? $e['start'];
	// An all-day entry sits on the calendar date, so compare it as that date at midnight in the display zone,
	// not as midnight UTC (which would slip a day across daylight saving).
	if( $e['allday'] ) {
		$startTs = ( new \DateTimeImmutable( gmdate( 'Y-m-d', $e['start'] ).' 00:00:00', $tz ) )->getTimestamp();
		$endTs   = ( new \DateTimeImmutable( gmdate( 'Y-m-d', $end ).' 00:00:00', $tz ) )->getTimestamp();
		$e['start_date'] = gmdate( 'D j M Y', $e['start'] );
		$e['last_date']  = gmdate( 'D j M Y', max( $e['start'], $end - 86400 ) );
	} else {
		$startTs = $e['start'];
		$endTs   = $end;
	}
	// A zero-length entry is a point; overlap test is start < windowEnd and end > windowStart (or a point inside it).
	if( $startTs >= $toTs || ( $endTs > $startTs ? $endTs <= $fromTs : $startTs < $fromTs ) ) {
		continue;
	}
	if( $q !== '' && stripos( $e['summary'].' '.$e['location'].' '.$e['description'], $q ) === false ) {
		continue;
	}
	$e['sort'] = $startTs;
	$e['multiday'] = $e['allday'] ? ( $e['last_date'] !== $e['start_date'] ) : false;
	$e['note'] = mb_strimwidth( preg_replace( '/\s+/', ' ', $e['description'] ), 0, 140, '…' );
	unset( $e['description'] );
	$entries[] = $e;
}
usort( $entries, fn( $a, $b ) => $a['sort'] <=> $b['sort'] );

$gBitSmarty->assign( 'entries',    $entries );
$gBitSmarty->assign( 'totalCount', count( $all ) );
$gBitSmarty->assign( 'from',       $from );
$gBitSmarty->assign( 'to',         $to );
$gBitSmarty->assign( 'q',          $q );
$gBitSmarty->assign( 'available',  $source->isAvailable() );
$gBitSmarty->assign( 'canAdd',     $source->isWritable() && $gBitUser->hasPermission( 'p_diary_update' ) );
$gBitSmarty->assign( 'lastSync',   $source->lastModified() );
$gBitSmarty->assign( 'todayTs',    $today->getTimestamp() );

$gBitSystem->display( 'bitpackage:diary/index.tpl', KernelTools::tra( 'Diary' ) );
