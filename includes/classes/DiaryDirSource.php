<?php
/**
 * Reads the diary's entries from a directory of .ics files, one calendar entry per file: the layout of a
 * Radicale collection on disk, or a copy of one. Read-only. A CalDAV source (talking to Radicale over HTTP)
 * will sit beside this one with the same all() contract once the write-through step is built.
 *
 * @package diary
 */

namespace Bitweaver\Diary;

class DiaryDirSource implements DiarySource {

	private static ?DiarySource $mSource = null;

	/** @var string directory holding the .ics files, with a trailing slash */
	private string $mDir;

	/** @var array<string,array> parsed entries by default zone, for the life of the request */
	private array $mCache = [];

	public function __construct( string $pDir ) {
		$this->mDir = rtrim( $pDir, '/' ).'/';
	}

	/**
	 * The source the site is configured for: Radicale over CalDAV when DIARY_CALDAV_PASSWORD is set, else the
	 * `diary_source_dir` config, else STORAGE_PKG_PATH/diary/calendar/. One object per request, since the list page,
	 * the calendar hook and the upcoming module may all ask.
	 */
	public static function configured(): DiarySource {
		global $gBitSystem;
		return self::$mSource ??= DiaryCalDavSource::fromConfig()
			?? new self( $gBitSystem->getConfig( 'diary_source_dir', STORAGE_PKG_PATH.'diary/calendar/' ) );
	}

	/** Use this source for the rest of the request instead of the configured one (tests point it at a scratch calendar). */
	public static function useSource( ?DiarySource $pSource ): void {
		self::$mSource = $pSource;
	}

	public function isAvailable(): bool {
		return is_dir( $this->mDir ) && is_readable( $this->mDir );
	}

	/**
	 * Every entry in the directory, oldest start first (entries with no start last).
	 *
	 * @return array<int,array<string,mixed>> each as DiaryIcs::parse() returns it, plus 'file' (the file name) and 'mtime'
	 */
	public function all( string $pDefaultTz = 'Europe/London' ): array {
		if( isset( $this->mCache[$pDefaultTz] ) ) {
			return $this->mCache[$pDefaultTz];
		}
		$ret = [];
		if( !$this->isAvailable() ) {
			return $ret;
		}
		foreach( glob( $this->mDir.'*.ics' ) ?: [] as $path ) {
			$text = @file_get_contents( $path );
			if( $text === false ) {
				continue;
			}
			foreach( DiaryIcs::parse( $text, $pDefaultTz ) as $entry ) {
				$entry['file']  = basename( $path );
				$entry['mtime'] = (int)@filemtime( $path );
				$ret[] = $entry;
			}
		}
		usort( $ret, fn( $a, $b ) => ( $a['start'] ?? PHP_INT_MAX ) <=> ( $b['start'] ?? PHP_INT_MAX ) );
		return $this->mCache[$pDefaultTz] = $ret;
	}

	public function isWritable(): bool {
		return false;
	}

	public function get( string $pUid ): ?array {
		foreach( $this->all() as $e ) {
			if( $e['uid'] === $pUid ) {
				return $e;
			}
		}
		return null;
	}

	/** The newest file modification time in the directory (when it was last synced), or 0. */
	public function lastModified(): int {
		$newest = 0;
		foreach( glob( $this->mDir.'*.ics' ) ?: [] as $path ) {
			$newest = max( $newest, (int)@filemtime( $path ) );
		}
		return $newest;
	}
}
