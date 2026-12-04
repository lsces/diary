{strip}
<div class="edit diary">
	<div class="header">
		<h1>{if $existing}{tr}Edit diary entry{/tr}{elseif $isCopy}{tr}Duplicate diary entry{/tr}{else}{tr}New diary entry{/tr}{/if}</h1>
	</div>
	<div class="body">
		{if $errors}<div class="alert alert-danger">{foreach $errors as $e}{$e|escape}<br />{/foreach}</div>{/if}
		{if $isCopy}<p class="help-block">{tr}A new entry, copied from the original: pick its date. The original is not changed.{/tr}</p>{/if}
		<form method="post" action="{$formUrl}">
			<input type="hidden" name="tk" value="{$gBitUser->mTicket}" />
			{if $existing}<input type="hidden" name="uid" value="{$existing.uid|escape}" /><input type="hidden" name="etag" value="{$existing.etag|escape}" />{/if}
			{if $isCopy}<input type="hidden" name="copy" value="{$smarty.request.copy|escape}" />{/if}

			<div class="form-group">
				{formlabel label="Title" for="summary"}
				{forminput}<input type="text" class="form-control" name="summary" id="summary" maxlength="250" value="{$form.summary|escape}" />{/forminput}
			</div>
			<div class="form-group">
				{forminput}<label class="checkbox"><input type="checkbox" name="allday" value="1"{if $form.allday} checked="checked"{/if} /> {tr}All day{/tr}</label>{/forminput}
			</div>
			<div class="form-group">
				{formlabel label="Starts" for="start_date"}
				{forminput}
					<input type="date" name="start_date" id="start_date" value="{$form.start_date|escape}" />
					<input type="time" name="start_time" value="{$form.start_time|escape}" />
				{/forminput}
			</div>
			<div class="form-group">
				{formlabel label="Ends" for="end_date"}
				{forminput}
					<input type="date" name="end_date" id="end_date" value="{$form.end_date|escape}" />
					<input type="time" name="end_time" value="{$form.end_time|escape}" />
					{formhelp note="All day: the last day, inclusive. Times are UK time."}
				{/forminput}
			</div>
			<div class="form-group">
				{formlabel label="Where" for="location"}
				{forminput}<input type="text" class="form-control" name="location" id="location" maxlength="250" value="{$form.location|escape}" />{/forminput}
			</div>
			<div class="form-group">
				{formlabel label="Notes" for="description"}
				{forminput}<textarea class="form-control" name="description" id="description" rows="4">{$form.description|escape}</textarea>{/forminput}
			</div>
			<div class="form-group">
				{formlabel label="Reminders"}
				{forminput}
					{foreach $alarmRows as $row}
						<div>
							<input type="number" min="0" max="999" name="alarm_n[]" value="{$row[0]|escape}" size="4" />
							<select name="alarm_u[]">{foreach $units as $u}<option value="{$u}"{if $u eq $row[1]} selected="selected"{/if}>{tr}{$u}{/tr}</option>{/foreach}</select>
							{tr}before the start{/tr}
						</div>
					{/foreach}
					{formhelp note="As many as you like (up to eight): the phone shows each one. Enter 0 for a reminder at the start. Leave a row blank to have none. Other reminders on the entry, such as one at a set time, are kept as they are."}
				{/forminput}
			</div>
			<div class="form-group submit">
				<input type="submit" class="btn btn-primary" name="save" value="{tr}Save{/tr}" />
				<a class="btn btn-default" href="{if $existing}{$smarty.const.DIARY_PKG_URL}view.php?uid={$existing.uid|escape:'url'}{else}{$smarty.const.DIARY_PKG_URL}index.php{/if}">{tr}Cancel{/tr}</a>
				{if $existing}<input type="submit" class="btn btn-danger pull-right" name="delete" value="{tr}Delete{/tr}" onclick="return confirm('{tr}Delete this entry from the calendar?{/tr}');" />{/if}
			</div>
		</form>
	</div>
</div>
{/strip}
