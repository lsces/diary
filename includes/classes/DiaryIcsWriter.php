<?php
/**
 * Writes the diary's calendar entries as iCalendar text for Radicale. Editing patches the entry's ORIGINAL text:
 * only SUMMARY, LOCATION, DESCRIPTION, the start/end, the stamps and the plain "N before the start" reminders are
 * replaced; every other line (a VTIMEZONE, ATTENDEE, URL, an X- property Thunderbird or the phone added, a reminder
 * that is not a simple before-the-start one) is kept as it was. A new entry is a minimal VCALENDAR/VEVENT.
 *
 * Fields: summary, location, description (strings), allday (bool), start and end (UTC epoch; for an all-day entry
 * the date at 00:00 UTC and the day AFTER the last day), tzid (zone to write a timed entry's local times in, or
 * null for UTC with a Z), alarms (list of minutes before the start).
 *
 * @package diary
 */

namespace Bitweaver\Diary;

class DiaryIcsWriter {

	/** Properties of the entry that a patch rewrites from the fields. */
	private const REPLACED = [ 'SUMMARY', 'LOCATION', 'DESCRIPTION', 'DTSTART', 'DTEND', 'DURATION', 'DTSTAMP', 'LAST-MODIFIED', 'SEQUENCE' ];

	public static function newUid(): string {
		$b = random_bytes( 16 );
		$b[6] = chr( ( ord( $b[6] ) & 0x0f ) | 0x40 );
		$b[8] = chr( ( ord( $b[8] ) & 0x3f ) | 0x80 );
		$h = bin2hex( $b );
		return substr( $h, 0, 8 ).'-'.substr( $h, 8, 4 ).'-'.substr( $h, 12, 4 ).'-'.substr( $h, 16, 4 ).'-'.substr( $h, 20 );
	}

	/** @param array<string,mixed> $pFields */
	public static function create( string $pUid, array $pFields ): string {
		$now = gmdate( 'Ymd\THis\Z' );
		$lines = [ 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//diary//Bitweaver//EN', 'BEGIN:VEVENT',
			'UID:'.$pUid, 'DTSTAMP:'.$now, 'CREATED:'.$now, 'LAST-MODIFIED:'.$now, 'SEQUENCE:0' ];
		array_push( $lines, ...self::fieldLines( $pFields ), ...self::alarmLines( $pFields ) );
		array_push( $lines, 'END:VEVENT', 'END:VCALENDAR' );
		return self::join( $lines );
	}

	/**
	 * @param  string               $pIcs     the entry's current text
	 * @param  array<string,mixed>  $pFields
	 */
	public static function patch( string $pIcs, array $pFields ): string {
		$lines = array_values( array_filter( DiaryIcs::unfold( $pIcs ), fn( $l ) => $l !== '' ) );
		$out = [];
		$depth = 0;
		$inEvent = false;
		$done = false;
		$alarm = null;
		$sequence = 0;
		foreach( $lines as $line ) {
			$u = strtoupper( $line );
			if( !$done && !$inEvent && $u === 'BEGIN:VEVENT' ) {
				$inEvent = true;
				$out[] = $line;
				continue;
			}
			if( $inEvent && $alarm === null && $u === 'BEGIN:VALARM' ) {
				$alarm = [ $line ];
				continue;
			}
			if( $alarm !== null ) {
				$alarm[] = $line;
				if( $u === 'END:VALARM' ) {
					if( !self::isSimpleAlarm( $alarm ) ) {
						array_push( $out, ...$alarm );              // not one the form can rebuild: keep it as it is
					}
					$alarm = null;
				}
				continue;
			}
			if( $inEvent && $u === 'END:VEVENT' ) {
				$fields = $pFields;
				$now = gmdate( 'Ymd\THis\Z' );
				array_push( $out, 'DTSTAMP:'.$now, 'LAST-MODIFIED:'.$now, 'SEQUENCE:'.( $sequence + 1 ),
					...self::fieldLines( $fields ), ...self::alarmLines( $fields ) );
				$out[] = $line;
				$inEvent = false;
				$done = true;
				continue;
			}
			if( $inEvent ) {
				$name = strtoupper( strstr( strtr( $line, ';', ':' ), ':', true ) ?: '' );
				if( $name === 'SEQUENCE' ) {
					$sequence = (int)substr( $line, strpos( $line, ':' ) + 1 );
				}
				if( in_array( $name, self::REPLACED, true ) ) {
					continue;
				}
			}
			$out[] = $line;
		}
		return self::join( $out );
	}

	/** @param string[] $pBlock the lines of one VALARM, BEGIN to END */
	private static function isSimpleAlarm( array $pBlock ): bool {
		$props = [];
		foreach( $pBlock as $line ) {
			[ $name, $params, $value ] = DiaryIcs::splitLine( $line );
			if( !in_array( $name, [ 'BEGIN', 'END' ], true ) && !isset( $props[$name] ) ) {
				$props[$name] = [ 'params' => $params, 'value' => $value ];
			}
		}
		return DiaryIcs::alarmFromProps( $props )['minutes'] !== null;
	}

	/** @return string[] */
	private static function fieldLines( array $f ): array {
		$lines = [ 'SUMMARY:'.self::escape( (string)$f['summary'] ) ];
		if( ( $f['location'] ?? '' ) !== '' ) {
			$lines[] = 'LOCATION:'.self::escape( $f['location'] );
		}
		if( ( $f['description'] ?? '' ) !== '' ) {
			$lines[] = 'DESCRIPTION:'.self::escape( $f['description'] );
		}
		$lines[] = self::dateLine( 'DTSTART', $f['start'], (bool)$f['allday'], $f['tzid'] ?? null );
		$lines[] = self::dateLine( 'DTEND', $f['end'], (bool)$f['allday'], $f['tzid'] ?? null );
		return $lines;
	}

	private static function dateLine( string $pName, int $pTs, bool $pAllDay, ?string $pTzid ): string {
		if( $pAllDay ) {
			return $pName.';VALUE=DATE:'.gmdate( 'Ymd', $pTs );
		}
		if( $pTzid !== null && $pTzid !== '' && $pTzid !== 'UTC' ) {
			try {
				$dt = ( new \DateTimeImmutable( '@'.$pTs ) )->setTimezone( new \DateTimeZone( $pTzid ) );
				return $pName.';TZID='.$pTzid.':'.$dt->format( 'Ymd\THis' );
			} catch( \Exception $e ) {
				// unknown zone: fall through to UTC
			}
		}
		return $pName.':'.gmdate( 'Ymd\THis\Z', $pTs );
	}

	/** @return string[] */
	private static function alarmLines( array $f ): array {
		$lines = [];
		foreach( array_unique( array_map( 'intval', $f['alarms'] ?? [] ) ) as $m ) {
			array_push( $lines, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'TRIGGER:'.self::trigger( $m ),
				'DESCRIPTION:'.self::escape( (string)$f['summary'] ), 'END:VALARM' );
		}
		return $lines;
	}

	/** A reminder N minutes before the start, as the shortest exact iCalendar duration. */
	public static function trigger( int $pMinutes ): string {
		return match( true ) {
			$pMinutes <= 0           => 'PT0S',
			$pMinutes % 10080 === 0  => '-P'.( $pMinutes / 10080 ).'W',
			$pMinutes % 1440 === 0   => '-P'.( $pMinutes / 1440 ).'D',
			$pMinutes % 60 === 0     => '-PT'.( $pMinutes / 60 ).'H',
			default                  => '-PT'.$pMinutes.'M',
		};
	}

	private static function escape( string $pText ): string {
		return str_replace( [ '\\', ';', ',', "\r\n", "\r", "\n" ], [ '\\\\', '\;', '\,', '\n', '\n', '\n' ], $pText );
	}

	/** @param string[] $pLines unfolded lines */
	private static function join( array $pLines ): string {
		return implode( "\r\n", array_map( [ self::class, 'fold' ], $pLines ) )."\r\n";
	}

	/** Fold a line to 75 octets, never inside a UTF-8 character (RFC 5545 3.1). */
	private static function fold( string $pLine ): string {
		if( strlen( $pLine ) <= 75 ) {
			return $pLine;
		}
		$out = '';
		$cur = '';
		$limit = 75;
		foreach( preg_split( '//u', $pLine, -1, PREG_SPLIT_NO_EMPTY ) ?: [ $pLine ] as $ch ) {
			if( strlen( $cur ) + strlen( $ch ) > $limit ) {
				$out .= $cur."\r\n ";
				$cur = '';
				$limit = 74;
			}
			$cur .= $ch;
		}
		return $out.$cur;
	}
}
