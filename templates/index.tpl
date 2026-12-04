{strip}
<div class="display diary">
	<div class="header">
		<h1>{tr}Diary{/tr}</h1>
		<p>
			<a href="{$smarty.const.CALENDAR_PKG_URL}package_page.php?pkg=diary&amp;reset=1">{tr}Calendar view{/tr}</a>
			{if $canAdd}| <a href="{$smarty.const.DIARY_PKG_URL}edit.php">{tr}Add an entry{/tr}</a>{/if}
		</p>
		{if $smarty.request.deleted}<p class="alert alert-success">{tr}Entry deleted from the calendar.{/tr}</p>{/if}
	</div>
	<div class="body">
		{if !$available}
			<p class="alert alert-warning">{tr}The calendar source is not available here.{/tr}</p>
		{else}
			<form method="get" action="index.php" class="hidden-print">
				<div class="bitnav bitnav-3col">
					{include file="bitpackage:kernel/bitnav_range_inc.tpl" buttonLabel="Update" bumpDays=90 ownForm=false}
					<ul class="pagination">
						<li class="bitnav-picker">
							<label for="q">{tr}Search{/tr}</label>
							<input type="text" name="q" id="q" value="{$q|escape}" size="20" />
						</li>
					</ul>
				</div>
			</form>

			<p class="help-block">
				{$entries|@count} {tr}of{/tr} {$totalCount} {tr}entries in this window{/tr}.
				{tr}From the Radicale calendar, read{/tr} {$lastSync|bit_short_datetime}.
			</p>

			<table class="table table-condensed table-striped">
				<thead>
					<tr><th>{tr}When{/tr}</th><th>{tr}What{/tr}</th><th>{tr}Where{/tr}</th><th>{tr}Notes{/tr}</th></tr>
				</thead>
				<tbody>
					{foreach $entries as $e}
						<tr{if $e.status eq 'CANCELLED'} class="text-muted"{/if}>
							<td class="text-nowrap">
								{if $e.allday}
									{$e.start_date|escape}{if $e.multiday} &ndash; {$e.last_date|escape}{/if}
								{else}
									{$e.start|bit_short_datetime}{if $e.end && $e.end > $e.start} &ndash; {$e.end|bit_short_time}{/if}
								{/if}
							</td>
							<td>{if $e.uid}<a href="{$smarty.const.DIARY_PKG_URL}view.php?uid={$e.uid|escape:'url'}">{$e.summary|escape|default:'-'}</a>{else}{$e.summary|escape|default:'-'}{/if}{if $e.alarms} <small class="text-muted" title="{tr}Has a reminder{/tr}">&#9200;</small>{/if}{if $e.type eq 'VTODO'} <small class="text-muted">({tr}task{/tr})</small>{/if}{if $e.status eq 'CANCELLED'} <small>({tr}cancelled{/tr})</small>{/if}</td>
							<td>{$e.location|escape}</td>
							<td>{$e.note|escape}</td>
						</tr>
					{foreachelse}
						<tr class="norecords"><td colspan="4">{tr}Nothing in this window.{/tr}</td></tr>
					{/foreach}
				</tbody>
			</table>
		{/if}
	</div>
</div>
{/strip}
