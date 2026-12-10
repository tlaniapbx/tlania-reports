<form method="POST" action="?menu={$module_name}">
<table width="99%" border="0" cellspacing="0" cellpadding="0" align="center">
<tr>
  <td>
    <table width="100%" cellpadding="4" cellspacing="0" border="0">
      <tr>
        <td align="left">
          <input class="button" type="submit" name="edit" value="{$EDIT}">
			 {if $name neq 'Default'}
          <input class="button" type="submit" name="delete" value="{$DELETE}"  onClick="return confirmSubmit('{$CONFIRM_CONTINUE}')">
			 {/if}
			 <input class="button" type="submit" name="cancel" value="{$CANCEL}">
		  </td>        
     </tr>
   </table>
  </td>
</tr>
<tr>
  <td>
    <table width="100%" border="0" cellspacing="0" cellpadding="0" class="tabForm">
      <tr>
			<td width="15%"><b>{$Prefix.LABEL}: </b></td>
			<td width="25%">{$prefix|escape:'html'}</td>
			<td><b>{$Rate.LABEL} {$by_min}:</b></td>
			<td><b><a href="index.php?menu=currency" style="text-decoration:none;">{$currency|escape:'html'}</a>&nbsp;</b>{$rate|escape:'html'}</td>
			<td><b>{$Creation_Date.LABEL}: </b></td>
			<td>{$creation_date|escape:'html'}</td>
      </tr>
      <tr>
			<td><b>{$Name.LABEL}: </b></td>
			<td>{if $name eq 'Default'}{$DEFAULT_RATE_NAME|escape:'html'}{else}{$name|escape:'html'}{/if}</td>
			<td><b>{$Rate_offset.LABEL}: </b></td>
			<td><b><a href="index.php?menu=currency" style="text-decoration:none;">{$currency|escape:'html'}</a>&nbsp;</b>{$rate_offset|escape:'html'}</td>
			<td><b>{$Trunk.LABEL}: </b></td>
			<td>{$trunk|escape:'html'}</td>
			<td><b>{$Hidden_Digits.LABEL}: </b></td>
			<td>{$hidden_digits|escape:'html'}</td>
      </tr>
    </table>
  </td>
</tr>
</table>

<input type="hidden" name="id_rate" value="{$id_rate|escape:'html'}">
</form>
