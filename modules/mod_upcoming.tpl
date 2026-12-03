{strip}
{if $gBitSystem->isPackageActive( 'diary' ) && $gBitUser->hasPermission( 'p_diary_view' )}
	{bitmodule title="$moduleTitle" name="diary_upcoming"}
		{if $diaryUpcoming}
			<ul class="diaryupcoming">
			{foreach from=$diaryUpcoming item=u}
				<li{if $u.today} class="today"{/if}>
					<span class="calitem-time">{$u.when|escape}{if $u.time} {$u.time|escape}{/if}</span>
					<a href="{$u.url|escape}">{$u.title|escape}</a>
					{if $u.location}<span class="calitem-detail"> {$u.location|escape}</span>{/if}
				</li>
			{/foreach}
			</ul>
		{else}
			<p>{tr}Nothing coming up.{/tr}</p>
		{/if}
		<p><a href="{$smarty.const.CALENDAR_PKG_URL}package_page.php?pkg=diary">{tr}Diary calendar{/tr}</a></p>
	{/bitmodule}
{/if}
{/strip}
