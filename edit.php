<?php
/**
 * Add, change, duplicate or delete a diary entry. Every change is written straight to Radicale, the one master, and
 * only to the entry's own file: an edit patches the entry's original text (see DiaryIcsWriter) and is refused, not
 * merged, if the entry has changed in Radicale since the form was opened. Entries that repeat, and tasks, are viewed
 * but not edited here.
 *
 * ?uid=...  edit that entry;  ?copy=...  a new entry starting as a copy of that one;  ?date=YYYY-MM-DD  a new entry.
 *
 * @package diary
 */

namespace Bitweaver\Diary;

use Bitweaver\KernelTools;

require_once '../kernel/includes/setup_inc.php';

global $gBitSystem, $gBitSmarty, $gBitUser;

$gBitSystem->verifyPackage( 'diary' );
$gBitSystem->verifyPermission( 'p_diary_update' );

$source = DiaryDirSource::configured();
if( !$source->isWritable() ) {
	$gBitSystem->fatalError( KernelTools::tra( 'The diary source is read-only here.' ) );
}

$uid = (string)( $_REQUEST['uid'] ?? '' );
$copy = (string)( $_REQUEST['copy'] ?? '' );
$existing = null;
$template = null;
if( $uid !== '' ) {
	$existing = $source->get( $uid );
	if( $existing === null ) {
		$gBitSystem->fatalError( KernelTools::tra( 'That diary entry was not found. It may have been deleted.' ) );
	}
	if( $existing['type'] !== 'VEVENT' || !DiaryIcs::isSimple( $existing['ics'] ) ) {
		$gBitSystem->fatalError( KernelTools::tra( 'Repeating entries and tasks cannot be edited here yet. Use the calendar application.' ) );
	}
} elseif( $copy !== '' ) {
	$template = $source->get( $copy );
	if( $template === null ) {
		$gBitSystem->fatalError( KernelTools::tra( 'That diary entry was not found. It may have been deleted.' ) );
	}
}

$errors = [];
if( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$gBitUser->verifyTicket();
	if( $existing !== null ) {
		// The version the form was opened on, not the one read just now: Radicale then refuses the write (412) if the
		// entry was changed anywhere else in between, instead of the save quietly overwriting that change.
		$opened = (string)( $_POST['etag'] ?? '' );
		if( $opened === '' ) {
			$gBitSystem->fatalError( KernelTools::tra( 'The form is missing its version marker; reload the entry and try again.' ) );
		}
		$existing['etag'] = $opened;
	}
	if( isset( $_POST['delete'] ) && $existing !== null ) {
		$r = $source->delete( $existing );
		if( $r['ok'] ) {
			header( 'Location: '.DIARY_PKG_URL.'index.php?deleted=1' );
			die;
		}
		$errors[] = $r['conflict'] ? KernelTools::tra( 'This entry was changed elsewhere since you opened it. Nothing was deleted; reload it and try again.' )
			: KernelTools::tra( 'The calendar server refused the delete.' ).' ('.$r['status'].')';
		$form = DiaryForm::fromRequest( $_POST );
	} else {
		$form = DiaryForm::fromRequest( $_POST );
		[ $fields, $errors ] = DiaryForm::toFields( $form, $existing );
		if( $fields !== null ) {
			$newUid = $existing !== null ? $existing['uid'] : DiaryIcsWriter::newUid();
			$ics = $existing !== null ? DiaryIcsWriter::patch( $existing['ics'], $fields ) : DiaryIcsWriter::create( $newUid, $fields );
			$r = $source->save( $existing, $newUid, $ics );
			if( $r['ok'] ) {
				header( 'Location: '.DIARY_PKG_URL.'view.php?uid='.rawurlencode( $newUid ).'&saved=1' );
				die;
			}
			$errors[] = $r['conflict'] ? KernelTools::tra( 'This entry was changed elsewhere since you opened it, so nothing was saved. Reload it to see the current version.' )
				: KernelTools::tra( 'The calendar server refused the change.' ).' ('.$r['status'].')';
		}
	}
} elseif( $template !== null ) {
	$form = DiaryForm::fromEntry( $template );
	$today = ( new \DateTimeImmutable( 'now', new \DateTimeZone( DiaryForm::TZ ) ) )->format( 'Y-m-d' );
	$span = (int)( ( strtotime( $form['end_date'] ) - strtotime( $form['start_date'] ) ) / 86400 );
	$form['start_date'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string)( $_REQUEST['date'] ?? '' ) ) ? $_REQUEST['date'] : $today;
	$form['end_date'] = ( new \DateTimeImmutable( $form['start_date'] ) )->modify( '+'.max( 0, $span ).' days' )->format( 'Y-m-d' );
} else {
	$form = DiaryForm::fromEntry( $existing, (string)( $_REQUEST['date'] ?? '' ) );
}

// reminders as number+unit rows: those the entry has, then blank rows up to a few spare
$rows = [];
foreach( $form['alarms'] as $m ) {
	$rows[] = DiaryForm::splitMinutes( (int)$m );
}
for( $i = 0; $i < 3 && count( $rows ) < DiaryForm::MAX_ALARMS; $i++ ) {
	$rows[] = [ '', 'minutes' ];
}

$gBitSmarty->assign( 'form', $form );
$gBitSmarty->assign( 'errors', $errors );
$gBitSmarty->assign( 'alarmRows', $rows );
$gBitSmarty->assign( 'units', array_keys( DiaryForm::UNITS ) );
$gBitSmarty->assign( 'existing', $existing );
$gBitSmarty->assign( 'isCopy', $template !== null );
$gBitSmarty->assign( 'formUrl', DIARY_PKG_URL.'edit.php' );
$gBitSystem->display( 'bitpackage:diary/edit.tpl', $existing !== null ? KernelTools::tra( 'Edit diary entry' ) : KernelTools::tra( 'New diary entry' ) );
