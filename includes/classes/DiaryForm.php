<?php
/**
 * The edit form's data: an entry to form values and back, with validation. Dates and times are typed and shown in the
 * display zone (Europe/London); an entry is written as UTC instants, or as local time in the zone it already had.
 * All-day: the form's last day is inclusive, the stored end is the day after.
 *
 * @package diary
 */

namespace Bitweaver\Diary;

use Bitweaver\KernelTools;

class DiaryForm {

	public const TZ = 'Europe/London';
	public const MAX_ALARMS = 8;
	/** unit name => minutes */
	public const UNITS = [ 'minutes' => 1, 'hours' => 60, 'days' => 1440, 'weeks' => 10080 ];

	/**
	 * Form values for an existing entry (or a blank one on $pDate).
	 *
	 * @param  array<string,mixed>|null $pEntry
	 * @return array<string,mixed>
	 */
	public static function fromEntry( ?array $pEntry, string $pDate = '' ): array {
		$tz = new \DateTimeZone( self::TZ );
		if( $pEntry === null ) {
			$d = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $pDate ) ? $pDate : ( new \DateTimeImmutable( 'now', $tz ) )->format( 'Y-m-d' );
			return [ 'summary' => '', 'location' => '', 'description' => '', 'allday' => false, 'start_date' => $d, 'start_time' => '09:00',
				'end_date' => $d, 'end_time' => '10:00', 'alarms' => [] ];
		}
		$alarms = [];
		foreach( $pEntry['alarm_list'] ?? [] as $a ) {
			if( $a['minutes'] !== null ) {
				$alarms[] = $a['minutes'];
			}
		}
		$f = [ 'summary' => $pEntry['summary'], 'location' => $pEntry['location'], 'description' => $pEntry['description'],
			'allday' => $pEntry['allday'], 'alarms' => $alarms ];
		if( $pEntry['allday'] ) {
			$last = max( $pEntry['start'], ( $pEntry['end'] ?? $pEntry['start'] + 86400 ) - 86400 );
			$f += [ 'start_date' => gmdate( 'Y-m-d', $pEntry['start'] ), 'start_time' => '09:00', 'end_date' => gmdate( 'Y-m-d', $last ), 'end_time' => '10:00' ];
		} else {
			$s = ( new \DateTimeImmutable( '@'.$pEntry['start'] ) )->setTimezone( $tz );
			$e = ( new \DateTimeImmutable( '@'.( $pEntry['end'] ?? $pEntry['start'] ) ) )->setTimezone( $tz );
			$f += [ 'start_date' => $s->format( 'Y-m-d' ), 'start_time' => $s->format( 'H:i' ), 'end_date' => $e->format( 'Y-m-d' ), 'end_time' => $e->format( 'H:i' ) ];
		}
		return $f;
	}

	/**
	 * Form values from a posted request, cleaned.
	 *
	 * @param  array<string,mixed> $r
	 * @return array<string,mixed>
	 */
	public static function fromRequest( array $r ): array {
		$alarms = [];
		foreach( (array)( $r['alarm_n'] ?? [] ) as $i => $n ) {
			$n = trim( (string)$n );
			$unit = (string)( $r['alarm_u'][$i] ?? 'minutes' );
			if( $n !== '' && ctype_digit( $n ) && isset( self::UNITS[$unit] ) ) {
				$alarms[] = (int)$n * self::UNITS[$unit];
			}
		}
		$alarms = array_values( array_unique( $alarms ) );
		rsort( $alarms );
		return [
			'summary'     => trim( (string)( $r['summary'] ?? '' ) ),
			'location'    => trim( (string)( $r['location'] ?? '' ) ),
			'description' => trim( str_replace( "\r\n", "\n", (string)( $r['description'] ?? '' ) ) ),
			'allday'      => !empty( $r['allday'] ),
			'start_date'  => trim( (string)( $r['start_date'] ?? '' ) ),
			'start_time'  => trim( (string)( $r['start_time'] ?? '' ) ),
			'end_date'    => trim( (string)( $r['end_date'] ?? '' ) ),
			'end_time'    => trim( (string)( $r['end_time'] ?? '' ) ),
			'alarms'      => array_slice( $alarms, 0, self::MAX_ALARMS ),
		];
	}

	/**
	 * Check form values and turn them into the writer's fields.
	 *
	 * @param  array<string,mixed>      $f         form values
	 * @param  array<string,mixed>|null $pExisting the entry being edited, whose time zone a timed entry keeps
	 * @return array{0:array<string,mixed>|null,1:string[]} the writer fields (null if invalid) and the error messages
	 */
	public static function toFields( array $f, ?array $pExisting ): array {
		$errors = [];
		if( $f['summary'] === '' ) {
			$errors[] = KernelTools::tra( 'A title is required.' );
		}
		$sd = self::date( $f['start_date'] );
		$ed = $f['end_date'] === '' ? $sd : self::date( $f['end_date'] );
		if( $sd === null || $ed === null ) {
			$errors[] = KernelTools::tra( 'Dates must be in the form YYYY-MM-DD.' );
		}
		$out = [ 'summary' => $f['summary'], 'location' => $f['location'], 'description' => $f['description'], 'allday' => $f['allday'],
			'tzid' => null, 'alarms' => $f['alarms'] ];
		if( !$errors ) {
			if( $f['allday'] ) {
				if( $ed < $sd ) {
					$errors[] = KernelTools::tra( 'The last day is before the first.' );
				}
				$out['start'] = $sd;
				$out['end'] = $ed + 86400;
			} else {
				$tz = new \DateTimeZone( self::TZ );
				$st = self::time( $f['start_time'] );
				if( $st === null ) {
					$errors[] = KernelTools::tra( 'The start time must be HH:MM.' );
				} else {
					$out['start'] = ( new \DateTimeImmutable( gmdate( 'Y-m-d', $sd ).' '.$st, $tz ) )->getTimestamp();
					if( $f['end_time'] === '' && $f['end_date'] === '' ) {
						$out['end'] = $out['start'] + 3600;
					} else {
						$et = self::time( $f['end_time'] === '' ? $f['start_time'] : $f['end_time'] );
						if( $et === null ) {
							$errors[] = KernelTools::tra( 'The end time must be HH:MM.' );
						} else {
							$out['end'] = ( new \DateTimeImmutable( gmdate( 'Y-m-d', $ed ).' '.$et, $tz ) )->getTimestamp();
							if( $out['end'] < $out['start'] ) {
								$errors[] = KernelTools::tra( 'The end is before the start.' );
							}
						}
					}
				}
				// keep the zone a timed entry already had, so its own VTIMEZONE still applies
				if( $pExisting !== null && !$pExisting['allday'] && $pExisting['tzid'] !== '' && empty( $pExisting['tz_unknown'] ) && $pExisting['tzid'] !== 'UTC' ) {
					$out['tzid'] = $pExisting['tzid'];
				}
			}
		}
		return [ $errors ? null : $out, $errors ];
	}

	/** A date YYYY-MM-DD as its midnight UTC epoch, or null. */
	private static function date( string $p ): ?int {
		if( !preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $p, $m ) || !checkdate( (int)$m[2], (int)$m[3], (int)$m[1] ) || (int)$m[1] < 1970 || (int)$m[1] > 2100 ) {
			return null;
		}
		return gmmktime( 0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1] );
	}

	private static function time( string $p ): ?string {
		return preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $p ) ? $p.':00' : null;
	}

	/** A reminder's minutes as [ number, unit ] in the largest unit that divides it exactly. */
	public static function splitMinutes( int $pMinutes ): array {
		foreach( array_reverse( self::UNITS, true ) as $unit => $mins ) {
			if( $pMinutes >= $mins && $pMinutes % $mins === 0 ) {
				return [ intdiv( $pMinutes, $mins ), $unit ];
			}
		}
		return [ $pMinutes, 'minutes' ];
	}

	/** "15 minutes before", "1 day before", "at the start" */
	public static function describeMinutes( int $pMinutes ): string {
		if( $pMinutes <= 0 ) {
			return KernelTools::tra( 'at the start' );
		}
		[ $n, $unit ] = self::splitMinutes( $pMinutes );
		return $n.' '.KernelTools::tra( $n === 1 ? rtrim( $unit, 's' ) : $unit ).' '.KernelTools::tra( 'before' );
	}
}
