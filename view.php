<?php
/**
 * One diary entry, by its iCalendar UID: what Radicale holds for it, with Edit and Duplicate links for those who may.
 *
 * @package diary
 */

namespace Bitweaver\Diary;

use Bitweaver\KernelTools;

require_once '../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty, $gBitUser;

$gBitSystem->verifyPackage( 'diary' );
$gBitSystem->verifyPermission( 'p_diary_view' );

$source = DiaryDirSource::configured();
$entry = $source->get( (string)( $_REQUEST['uid'] ?? '' ) );
if( $entry === null ) {
	$gBitSystem->fatalError( KernelTools::tra( 'That diary entry was not found. It may have been deleted.' ) );
}

$tz = new \DateTimeZone( DiaryForm::TZ );
if( $entry['allday'] ) {
	$when = gmdate( 'D j M Y', $entry['start'] );
	$last = max( $entry['start'], ( $entry['end'] ?? $entry['start'] + 86400 ) - 86400 );
	if( $last > $entry['start'] ) {
		$when .= ' – '.gmdate( 'D j M Y', $last );
	}
	$when .= ' ('.KernelTools::tra( 'all day' ).')';
} else {
	$s = ( new \DateTimeImmutable( '@'.$entry['start'] ) )->setTimezone( $tz );
	$when = $s->format( 'D j M Y H:i' );
	if( $entry['end'] !== null && $entry['end'] > $entry['start'] ) {
		$e = ( new \DateTimeImmutable( '@'.$entry['end'] ) )->setTimezone( $tz );
		$when .= ' – '.( $e->format( 'Y-m-d' ) === $s->format( 'Y-m-d' ) ? $e->format( 'H:i' ) : $e->format( 'D j M Y H:i' ) );
	}
}
$alarms = [];
foreach( $entry['alarm_list'] ?? [] as $a ) {
	$alarms[] = $a['minutes'] !== null ? DiaryForm::describeMinutes( $a['minutes'] ) : $a['trigger'];
}

$canEdit = $source->isWritable() && $gBitUser->hasPermission( 'p_diary_update' );
$gBitSmarty->assign( 'entry', $entry );
$gBitSmarty->assign( 'when', $when );
$gBitSmarty->assign( 'alarmText', $alarms );
$gBitSmarty->assign( 'canEdit', $canEdit && $entry['type'] === 'VEVENT' && DiaryIcs::isSimple( $entry['ics'] ?? '' ) );
$gBitSmarty->assign( 'repeats', $entry['type'] === 'VEVENT' && isset( $entry['ics'] ) && !DiaryIcs::isSimple( $entry['ics'] ) );
$gBitSmarty->assign( 'saved', !empty( $_REQUEST['saved'] ) );
$gBitSystem->display( 'bitpackage:diary/view.tpl', $entry['summary'] !== '' ? $entry['summary'] : KernelTools::tra( 'Diary entry' ) );
