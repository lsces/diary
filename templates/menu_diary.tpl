{strip}
{if !empty($packageMenuTitle)}<a class="dropdown-toggle" data-toggle="dropdown" href="#"> {tr}{$packageMenuTitle}{/tr} <b class="caret"></b></a>{/if}
<ul class="{$packageMenuClass}">
	<li><a class="item" href="{$smarty.const.DIARY_PKG_URL}index.php">{tr}Diary{/tr}</a></li>
	<li><a class="item" href="{$smarty.const.CALENDAR_PKG_URL}package_page.php?pkg=diary&amp;reset=1">{tr}Calendar{/tr}</a></li>
	{if $gBitUser->hasPermission( 'p_diary_update' )}<li><a class="item" href="{$smarty.const.DIARY_PKG_URL}edit.php">{tr}Add an entry{/tr}</a></li>{/if}
</ul>
{/strip}
