<?php
/**
 * A small iCalendar (RFC 5545) reader for the diary: turns the text of one .ics file into plain arrays, one per
 * VEVENT or VTODO. Read-only on purpose - the original text is what Radicale keeps and what an edit will later
 * patch, so nothing here tries to rebuild a calendar entry from the parsed fields.
 *
 * Times are returned as UTC epoch seconds, the way bitweaver holds every date. A time with a TZID is resolved
 * against that IANA zone (so the daylight-saving rules of the date itself apply); a UTC time ends in Z; a
 * floating time (no zone) is taken in the default zone. An all-day entry (VALUE=DATE) has no zone at all: its
 * start is midnight UTC of the calendar date and 'allday' is true, so it must be shown as a date, never shifted
 * into local time. For an all-day entry DTEND is the day AFTER the last day (RFC), and 'end' keeps it that way.
 *
 * @package diary
 */

namespace Bitweaver\Diary;

class DiaryIcs {

	/** The components worth listing; everything else (VTIMEZONE, VALARM, ...) is skipped or counted. */
	private const LISTED = [ 'VEVENT', 'VTODO' ];

	/**
	 * @param  string $pText         the contents of one .ics file
	 * @param  string $pDefaultTz    zone for a floating time and for a TZID PHP does not know
	 * @return array<int,array<string,mixed>>
	 */
	public static function parse( string $pText, string $pDefaultTz = 'Europe/London' ): array {
		$ret = [];
		$stack = [];
		$cur = null;
		foreach( self::unfold( $pText ) as $line ) {
			if( $line === '' ) {
				continue;
			}
			[ $name, $params, $value ] = self::splitLine( $line );
			if( $name === 'BEGIN' ) {
				$stack[] = strtoupper( $value );
				if( in_array( end( $stack ), self::LISTED, true ) && count( $stack ) === 2 ) {
					$cur = [ 'type' => end( $stack ), 'props' => [], 'alarms' => 0 ];
				} elseif( $cur !== null && end( $stack ) === 'VALARM' ) {
					$cur['alarms']++;
				}
				continue;
			}
			if( $name === 'END' ) {
				$closed = array_pop( $stack );
				if( $cur !== null && $closed === $cur['type'] && count( $stack ) === 1 ) {
					$ret[] = self::build( $cur, $pDefaultTz );
					$cur = null;
				}
				continue;
			}
			// Only the properties of the component itself, not those nested in a VALARM inside it.
			if( $cur !== null && count( $stack ) === 2 && !isset( $cur['props'][$name] ) ) {
				$cur['props'][$name] = [ 'params' => $params, 'value' => $value ];
			}
		}
		return $ret;
	}

	/**
	 * Undo RFC 5545 line folding (a CRLF followed by one space or tab continues the previous line).
	 *
	 * @return string[]
	 */
	public static function unfold( string $pText ): array {
		$pText = str_replace( [ "\r\n", "\r" ], "\n", $pText );
		$pText = preg_replace( '/\n[ \t]/', '', $pText );
		return explode( "\n", $pText );
	}

	/**
	 * Split "NAME;PARAM=a;PARAM2=\"b:c\":value" into [ NAME, [PARAM => a, ...], value ]. The first colon outside
	 * double quotes ends the name and parameters.
	 *
	 * @return array{0:string,1:array<string,string>,2:string}
	 */
	private static function splitLine( string $pLine ): array {
		$inQuote = false;
		$colon = null;
		$len = strlen( $pLine );
		for( $i = 0; $i < $len; $i++ ) {
			$ch = $pLine[$i];
			if( $ch === '"' ) {
				$inQuote = !$inQuote;
			} elseif( $ch === ':' && !$inQuote ) {
				$colon = $i;
				break;
			}
		}
		if( $colon === null ) {
			return [ strtoupper( $pLine ), [], '' ];
		}
		$head  = substr( $pLine, 0, $colon );
		$value = substr( $pLine, $colon + 1 );
		$parts = preg_split( '/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', $head );
		$name  = strtoupper( array_shift( $parts ) );
		$params = [];
		foreach( $parts as $part ) {
			if( ( $eq = strpos( $part, '=' ) ) !== false ) {
				$params[strtoupper( substr( $part, 0, $eq ) )] = trim( substr( $part, $eq + 1 ), '"' );
			}
		}
		return [ $name, $params, $value ];
	}

	/** Unescape an iCalendar TEXT value (\n \N \, \; \\). */
	public static function text( string $pValue ): string {
		return preg_replace_callback( '/\\\\(.)/s', fn( $m ) => in_array( $m[1], [ 'n', 'N' ], true ) ? "\n" : $m[1], $pValue );
	}

	/**
	 * @param  array{type:string,props:array,alarms:int} $pCur
	 * @return array<string,mixed>
	 */
	private static function build( array $pCur, string $pDefaultTz ): array {
		$p = $pCur['props'];
		$get = fn( string $k ): string => isset( $p[$k] ) ? self::text( $p[$k]['value'] ) : '';

		$start = isset( $p['DTSTART'] ) ? self::dateTime( $p['DTSTART'], $pDefaultTz ) : null;
		$endSrc = $p['DTEND'] ?? ( $p['DUE'] ?? null );
		$end = $endSrc ? self::dateTime( $endSrc, $pDefaultTz ) : null;
		$allday = (bool)( $start['allday'] ?? false );
		$endTs = $end['ts'] ?? null;
		if( $endTs === null && $start !== null ) {
			if( isset( $p['DURATION'] ) && ( $dur = self::duration( $p['DURATION']['value'] ) ) !== null ) {
				$endTs = $start['ts'] + $dur;
			} elseif( $allday ) {
				$endTs = $start['ts'] + 86400;
			}
		}

		return [
			'type'        => $pCur['type'],
			'uid'         => $get( 'UID' ),
			'summary'     => $get( 'SUMMARY' ),
			'location'    => $get( 'LOCATION' ),
			'description' => $get( 'DESCRIPTION' ),
			'status'      => strtoupper( $get( 'STATUS' ) ),
			'categories'  => $get( 'CATEGORIES' ),
			'rrule'       => isset( $p['RRULE'] ) ? $p['RRULE']['value'] : null,
			'start'       => $start['ts'] ?? null,
			'end'         => $endTs,
			'allday'      => $allday,
			'tzid'        => $start['tzid'] ?? '',
			'tz_unknown'  => (bool)( $start['tz_unknown'] ?? false ),
			'alarms'      => $pCur['alarms'],
		];
	}

	/**
	 * One DTSTART/DTEND/DUE value to [ts, allday, tzid, tz_unknown].
	 *
	 * @param  array{params:array<string,string>,value:string} $pProp
	 * @return array{ts:int,allday:bool,tzid:string,tz_unknown:bool}|null
	 */
	private static function dateTime( array $pProp, string $pDefaultTz ): ?array {
		$v = trim( $pProp['value'] );
		$params = $pProp['params'];
		if( ( $params['VALUE'] ?? '' ) === 'DATE' || preg_match( '/^\d{8}$/', $v ) ) {
			if( !preg_match( '/^(\d{4})(\d{2})(\d{2})/', $v, $m ) ) {
				return null;
			}
			return [ 'ts' => gmmktime( 0, 0, 0, (int)$m[2], (int)$m[3], (int)$m[1] ), 'allday' => true, 'tzid' => '', 'tz_unknown' => false ];
		}
		if( !preg_match( '/^\d{8}T\d{6}Z?$/', $v ) ) {
			return null;
		}
		if( substr( $v, -1 ) === 'Z' ) {
			$dt = \DateTimeImmutable::createFromFormat( 'Ymd\THis\Z', $v, new \DateTimeZone( 'UTC' ) );
			return $dt ? [ 'ts' => $dt->getTimestamp(), 'allday' => false, 'tzid' => 'UTC', 'tz_unknown' => false ] : null;
		}
		$tzid = $params['TZID'] ?? '';
		$unknown = false;
		try {
			$tz = new \DateTimeZone( $tzid !== '' ? $tzid : $pDefaultTz );
		} catch( \Exception $e ) {
			$tz = new \DateTimeZone( $pDefaultTz );
			$unknown = true;
		}
		$dt = \DateTimeImmutable::createFromFormat( 'Ymd\THis', $v, $tz );
		return $dt ? [ 'ts' => $dt->getTimestamp(), 'allday' => false, 'tzid' => $tzid !== '' ? $tzid : $pDefaultTz, 'tz_unknown' => $unknown ] : null;
	}

	/** An iCalendar DURATION (P1D, PT1H30M, P1W) in seconds, or null if it does not read. */
	private static function duration( string $pValue ): ?int {
		if( !preg_match( '/^([+-])?P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', trim( $pValue ), $m ) ) {
			return null;
		}
		$secs = ( (int)( $m[2] ?? 0 ) * 604800 ) + ( (int)( $m[3] ?? 0 ) * 86400 ) + ( (int)( $m[4] ?? 0 ) * 3600 ) + ( (int)( $m[5] ?? 0 ) * 60 ) + (int)( $m[6] ?? 0 );
		return ( $m[1] ?? '' ) === '-' ? -$secs : $secs;
	}
}
