<?php

// No tables and no xref vocabulary yet: this first step only reads the Radicale calendar and lists it.
// Events and tasks will be liberty content with xref items (WHEN, WHERE, WITH, ICS, ALARM, NOTE) when the
// store/edit steps are built; see README.md for the plan.

global $gBitInstaller;

$gBitInstaller->registerPackageInfo( DIARY_PKG_NAME, [
	'description' => 'Diary lists and edits calendar events and tasks held in a Radicale (CalDAV) server.',
	'license'     => '<a href="http://www.gnu.org/licenses/licenses.html#LGPL">LGPL</a>',
] );

$gBitInstaller->registerUserPermissions( DIARY_PKG_NAME, [
	[ 'p_diary_view',   'Can view the diary',        'registered', DIARY_PKG_NAME ],
	[ 'p_diary_update', 'Can add and edit diary entries', 'editors',    DIARY_PKG_NAME ],
	[ 'p_diary_admin',  'Can administer the diary',  'admin',      DIARY_PKG_NAME ],
] );
