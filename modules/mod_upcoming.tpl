{strip}
{if $gBitSystem->isPackageActive( 'diary' ) && $gBitUser->hasPermission( 'p_diary_view' )}
	{bitmodule title="$moduleTitle" name="diary_upcoming"}
		{if $diaryUpcoming}
			<table class="table table-condensed diaryupcoming">
			{foreach from=$diaryUpcoming item=u}
				<tr{if $u.today} class="active"{/if}>
					<td class="text-nowrap"><strong>{$u.when|escape}</strong>{if $u.time}<br />{$u.time|escape}{/if}</td>
					<td><a href="{$u.url|escape}">{$u.title|escape}</a>{if $u.location}<br /><small class="text-muted">{$u.location|escape}</small>{/if}</td>
				</tr>
			{/foreach}
			</table>
		{else}
			<p>{tr}Nothing coming up.{/tr}</p>
		{/if}
		<p><a href="{$smarty.const.CALENDAR_PKG_URL}package_page.php?pkg=diary&amp;reset=1">{tr}Diary calendar{/tr}</a></p>
	{/bitmodule}
{/if}
{/strip}
