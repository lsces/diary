<?php
/**
 * Where the diary's entries come from: the contract the list page, the calendar view and the upcoming module use.
 * Today a directory of .ics files (DiaryDirSource) or Radicale over CalDAV (DiaryCalDavSource).
 *
 * @package diary
 */

namespace Bitweaver\Diary;

interface DiarySource {

	public function isAvailable(): bool;

	/**
	 * @return array<int,array<string,mixed>> every entry, oldest start first, each as DiaryIcs::parse() returns it plus 'file' and 'mtime'
	 */
	public function all( string $pDefaultTz = 'Europe/London' ): array;

	/** When the data was last read from the master (or the newest file time), or 0. */
	public function lastModified(): int;
}
