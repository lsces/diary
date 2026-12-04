<?php
/**
 * Reads the diary's entries from a CalDAV calendar collection (Radicale), read-only. The whole calendar is fetched
 * with one REPORT and kept in a cache file; each request then asks the server only for the collection's change tag
 * (a small PROPFIND) and refetches when it has moved, so a page costs one light request, not the full calendar.
 * If the server cannot be reached the last cached copy is used, and isAvailable() is false only when there is none.
 *
 * Configured by DIARY_CALDAV_URL / _USER / _PASSWORD (the site's config_inc.php, beside the database login).
 * Each entry also carries 'href' and 'etag', which the write-through step will need.
 *
 * @package diary
 */

namespace Bitweaver\Diary;

class DiaryCalDavSource implements DiarySource {

	private const CTAG_XML = '<d:propfind xmlns:d="DAV:" xmlns:cs="http://calendarserver.org/ns/"><d:prop><cs:getctag/></d:prop></d:propfind>';
	private const REPORT_XML = '<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:prop><d:getetag/><c:calendar-data/></d:prop><c:filter><c:comp-filter name="VCALENDAR"/></c:filter></c:calendar-query>';

	private string $mUrl;
	private string $mUser;
	private string $mPassword;
	private string $mCacheFile;
	/** @var array{ctag:string,fetched:int,items:array<int,array{href:string,etag:string,ics:string}>}|null */
	private ?array $mData = null;
	/** @var array<string,array> */
	private array $mParsed = [];

	public function __construct( string $pUrl, string $pUser, string $pPassword, string $pCacheFile ) {
		$this->mUrl = rtrim( $pUrl, '/' ).'/';
		$this->mUser = $pUser;
		$this->mPassword = $pPassword;
		$this->mCacheFile = $pCacheFile;
	}

	/** The source for this site's config, or null when no password is set. */
	public static function fromConfig(): ?self {
		if( !defined( 'DIARY_CALDAV_URL' ) || !defined( 'DIARY_CALDAV_PASSWORD' ) || DIARY_CALDAV_PASSWORD === '' ) {
			return null;
		}
		return new self( DIARY_CALDAV_URL, defined( 'DIARY_CALDAV_USER' ) ? DIARY_CALDAV_USER : '', DIARY_CALDAV_PASSWORD, STORAGE_PKG_PATH.'diary/caldav-cache.json' );
	}

	public function isAvailable(): bool {
		return $this->load()['items'] !== [] || $this->load()['fetched'] > 0;
	}

	public function lastModified(): int {
		return $this->load()['fetched'];
	}

	public function all( string $pDefaultTz = 'Europe/London' ): array {
		if( isset( $this->mParsed[$pDefaultTz] ) ) {
			return $this->mParsed[$pDefaultTz];
		}
		$data = $this->load();
		$ret = [];
		foreach( $data['items'] as $item ) {
			foreach( DiaryIcs::parse( $item['ics'], $pDefaultTz ) as $entry ) {
				$entry['file']  = basename( $item['href'] );
				$entry['href']  = $item['href'];
				$entry['etag']  = $item['etag'];
				$entry['mtime'] = $data['fetched'];
				$ret[] = $entry;
			}
		}
		usort( $ret, fn( $a, $b ) => ( $a['start'] ?? PHP_INT_MAX ) <=> ( $b['start'] ?? PHP_INT_MAX ) );
		return $this->mParsed[$pDefaultTz] = $ret;
	}

	/** @return array{ctag:string,fetched:int,items:array} */
	private function load(): array {
		if( $this->mData !== null ) {
			return $this->mData;
		}
		$cached = null;
		if( is_readable( $this->mCacheFile ) ) {
			$j = json_decode( (string)@file_get_contents( $this->mCacheFile ), true );
			if( is_array( $j ) && isset( $j['ctag'], $j['items'] ) ) {
				$cached = $j + [ 'fetched' => (int)@filemtime( $this->mCacheFile ) ];
			}
		}
		$ctag = $this->fetchCtag();
		if( $ctag === null ) {
			return $this->mData = $cached ?? [ 'ctag' => '', 'fetched' => 0, 'items' => [] ];   // server unreachable
		}
		if( $cached !== null && $cached['ctag'] === $ctag ) {
			return $this->mData = $cached;
		}
		$items = $this->fetchAll();
		if( $items === null ) {
			return $this->mData = $cached ?? [ 'ctag' => '', 'fetched' => 0, 'items' => [] ];
		}
		$data = [ 'ctag' => $ctag, 'fetched' => time(), 'items' => $items ];
		$dir = dirname( $this->mCacheFile );
		if( ( is_dir( $dir ) || @mkdir( $dir, 0770, true ) ) && @file_put_contents( $this->mCacheFile.'.tmp', json_encode( $data ), LOCK_EX ) !== false ) {
			@chmod( $this->mCacheFile.'.tmp', 0660 );
			@rename( $this->mCacheFile.'.tmp', $this->mCacheFile );
		}
		return $this->mData = $data;
	}

	public function isWritable(): bool {
		return true;
	}

	public function get( string $pUid ): ?array {
		foreach( $this->load()['items'] as $item ) {
			if( stripos( $item['ics'], $pUid ) === false ) {
				continue;
			}
			foreach( DiaryIcs::parse( $item['ics'] ) as $entry ) {
				if( $entry['uid'] === $pUid ) {
					return $entry + [ 'file' => basename( $item['href'] ), 'href' => $item['href'], 'etag' => $item['etag'], 'ics' => $item['ics'], 'mtime' => $this->load()['fetched'] ];
				}
			}
		}
		return null;
	}

	/**
	 * Create (no $pExisting: refused if the file name is already taken) or replace (with $pExisting, as returned by
	 * get(): refused if Radicale's copy has changed since that was read) an entry.
	 *
	 * @param  array<string,mixed>|null $pExisting
	 * @return array{ok:bool,status:int,conflict:bool}
	 */
	public function save( ?array $pExisting, string $pUid, string $pIcs ): array {
		if( $pExisting !== null ) {
			$url = $this->origin().$pExisting['href'];
			$cond = 'If-Match: "'.$pExisting['etag'].'"';
		} else {
			$url = $this->mUrl.rawurlencode( $pUid ).'.ics';
			$cond = 'If-None-Match: *';
		}
		$r = $this->http( 'PUT', $pIcs, [ 'Content-Type: text/calendar; charset=utf-8', $cond ], $url );
		return $this->afterWrite( $r['code'], [ 201, 204 ] );
	}

	/** @param array<string,mixed> $pExisting as returned by get() */
	public function delete( array $pExisting ): array {
		$r = $this->http( 'DELETE', '', [ 'If-Match: "'.$pExisting['etag'].'"' ], $this->origin().$pExisting['href'] );
		return $this->afterWrite( $r['code'], [ 200, 204 ] );
	}

	/** @return array{ok:bool,status:int,conflict:bool} */
	private function afterWrite( int $pCode, array $pGood ): array {
		$ok = in_array( $pCode, $pGood, true );
		if( $ok ) {
			@unlink( $this->mCacheFile );     // the collection has changed: next read fetches it again
			$this->mData = null;
			$this->mParsed = [];
		}
		return [ 'ok' => $ok, 'status' => $pCode, 'conflict' => in_array( $pCode, [ 409, 412 ], true ) ];
	}

	/** scheme and host of the server, so an entry's /path href can be requested */
	private function origin(): string {
		$u = parse_url( $this->mUrl );
		return $u['scheme'].'://'.$u['host'].( isset( $u['port'] ) ? ':'.$u['port'] : '' );
	}

	private function fetchCtag(): ?string {
		$body = $this->request( 'PROPFIND', self::CTAG_XML, [ 'Depth: 0' ] );
		if( $body === null || !preg_match( '#<(?:\w+:)?getctag[^>]*>([^<]+)<#', $body, $m ) ) {
			return null;
		}
		return trim( $m[1] );
	}

	/** @return array<int,array{href:string,etag:string,ics:string}>|null */
	private function fetchAll(): ?array {
		$body = $this->request( 'REPORT', self::REPORT_XML, [ 'Depth: 1' ] );
		if( $body === null ) {
			return null;
		}
		$doc = new \DOMDocument();
		if( !@$doc->loadXML( $body, LIBXML_NONET ) ) {
			return null;
		}
		$items = [];
		foreach( $doc->getElementsByTagNameNS( 'DAV:', 'response' ) as $resp ) {
			$href = $resp->getElementsByTagNameNS( 'DAV:', 'href' )->item( 0 )?->textContent ?? '';
			$ics  = $resp->getElementsByTagNameNS( 'urn:ietf:params:xml:ns:caldav', 'calendar-data' )->item( 0 )?->textContent ?? '';
			$etag = $resp->getElementsByTagNameNS( 'DAV:', 'getetag' )->item( 0 )?->textContent ?? '';
			if( $ics !== '' ) {
				$items[] = [ 'href' => $href, 'etag' => trim( $etag, '" ' ), 'ics' => $ics ];
			}
		}
		return $items;
	}

	private function request( string $pMethod, string $pXml, array $pHeaders ): ?string {
		$r = $this->http( $pMethod, $pXml, array_merge( [ 'Content-Type: application/xml; charset=utf-8' ], $pHeaders ) );
		return $r['code'] === 207 ? $r['body'] : null;
	}

	/** @return array{code:int,body:string} */
	private function http( string $pMethod, string $pBody, array $pHeaders, ?string $pUrl = null ): array {
		$ch = curl_init( $pUrl ?? $this->mUrl );
		curl_setopt_array( $ch, [
			CURLOPT_CUSTOMREQUEST  => $pMethod,
			CURLOPT_POSTFIELDS     => $pBody,
			CURLOPT_HTTPHEADER     => $pHeaders,
			CURLOPT_USERPWD        => $this->mUser.':'.$this->mPassword,
			CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_TIMEOUT        => 15,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
		] );
		$body = curl_exec( $ch );
		return [ 'code' => $body === false ? 0 : (int)curl_getinfo( $ch, CURLINFO_RESPONSE_CODE ), 'body' => $body === false ? '' : (string)$body ];
	}
}
