{strip}
<div class="display diary">
	<div class="header">
		<h1>{$entry.summary|escape|default:"{tr}Untitled{/tr}"}</h1>
		<p>
			<a href="{$smarty.const.DIARY_PKG_URL}index.php">{tr}Diary list{/tr}</a> |
			<a href="{$smarty.const.CALENDAR_PKG_URL}package_page.php?pkg=diary&amp;reset=1">{tr}Calendar view{/tr}</a>
			{if $canEdit}
				| <a href="{$smarty.const.DIARY_PKG_URL}edit.php?uid={$entry.uid|escape:'url'}">{tr}Edit{/tr}</a>
				| <a href="{$smarty.const.DIARY_PKG_URL}edit.php?copy={$entry.uid|escape:'url'}">{tr}Duplicate{/tr}</a>
			{/if}
		</p>
	</div>
	<div class="body">
		{if $saved}<p class="alert alert-success">{tr}Saved to the calendar.{/tr}</p>{/if}
		{if $repeats}<p class="alert alert-info">{tr}This entry repeats or has exceptions; it can be viewed here but is edited in the calendar application.{/tr}</p>{/if}
		<dl class="dl-horizontal">
			<dt>{tr}When{/tr}</dt><dd>{$when|escape}</dd>
			{if $entry.location}<dt>{tr}Where{/tr}</dt><dd>{$entry.location|escape}</dd>{/if}
			{if $entry.description}<dt>{tr}Notes{/tr}</dt><dd>{$entry.description|escape|nl2br}</dd>{/if}
			{if $alarmText}<dt>{tr}Reminders{/tr}</dt><dd>{foreach $alarmText as $a}{$a|escape}{if !$a@last}<br />{/if}{/foreach}</dd>{/if}
			{if $entry.status}<dt>{tr}Status{/tr}</dt><dd>{$entry.status|escape}</dd>{/if}
		</dl>
	</div>
</div>
{/strip}
