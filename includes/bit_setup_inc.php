<?php
global $gBitSystem;

$pRegisterHash = [
	'package_name' => 'diary',
	'package_path' => dirname( dirname( __FILE__ ) ).'/',
	'homeable'     => true,
];
// fix to quieten down VS Code which can't see the dynamic creation of these ...
define( 'DIARY_PKG_NAME', $pRegisterHash['package_name'] );
define( 'DIARY_PKG_URL', BIT_ROOT_URL . basename( $pRegisterHash['package_path'] ) . '/' );
define( 'DIARY_PKG_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/' );
define( 'DIARY_PKG_INCLUDE_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/includes/');
define( 'DIARY_PKG_CLASS_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/includes/classes/');
define( 'DIARY_PKG_ADMIN_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/admin/');

$gBitSystem->registerPackage( $pRegisterHash );

if( $gBitSystem->isPackageActive( 'diary' ) ) {
	$gBitSystem->registerAppMenu( [
		'package_name'  => DIARY_PKG_NAME,
		'index_url'     => DIARY_PKG_URL.'index.php',
		'menu_template' => 'bitpackage:diary/menu_diary.tpl',
	] );
}
