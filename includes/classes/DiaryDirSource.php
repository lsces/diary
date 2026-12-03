<?php
/**
 * Reads the diary's entries from a directory of .ics files, one calendar entry per file: the layout of a
 * Radicale collection on disk, or a copy of one. Read-only. A CalDAV source (talking to Radicale over HTTP)
 * will sit beside this one with the same all() contract once the write-through step is built.
 *
 * @package diary
 */

namespace Bitweaver\Diary;

class DiaryDirSource {

	/** @var string directory holding the .ics files, with a trailing slash */
	private string $mDir;

	/** @var array<string,array> parsed entries by default zone, for the life of the request */
	private array $mCache = [];

	public function __construct( string $pDir ) {
		$this->mDir = rtrim( $pDir, '/' ).'/';
	}

	/**
	 * The source the site is configured for: the `diary_source_dir` config, else STORAGE_PKG_PATH/diary/calendar/.
	 * Parsed once per request, since the list page and the calendar hook may both ask.
	 */
	public static function configured(): self {
		global $gBitSystem;
		static $source = null;
		return $source ??= new self( $gBitSystem->getConfig( 'diary_source_dir', STORAGE_PKG_PATH.'diary/calendar/' ) );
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

	/** The newest file modification time in the directory (when it was last synced), or 0. */
	public function lastModified(): int {
		$newest = 0;
		foreach( glob( $this->mDir.'*.ics' ) ?: [] as $path ) {
			$newest = max( $newest, (int)@filemtime( $path ) );
		}
		return $newest;
	}
}
