<?php 
// WARNING, this is a read only file created by import scripts
// WARNING
// WARNING,  Changes made to this file will be clobbered
// WARNING
// WARNING,  Please make changes on poeditor instead of here
// 
// 
?>
subject: {if:transfer.files>1}Filene er ikkje lenger tilgjengelege{else}Fila er ikkje lenger tilgjengeleg{endif} for nedlasting
subject: {if:transfer.subject}(filer ikkje lenger tilgjengelege) {transfer.subject}{endif}

{alternative:plain}

Hei

Avsendaren ({transfer.user_email}) har sletta overføring nr. {transfer.id} frå {cfg:site_name}, og ho er ikkje lenger tilgjengeleg for nedlasting.

Med venleg helsing
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    Avsendaren (<a href="mailto:{transfer.user_email}">{transfer.user_email}</a>) har sletta overføring nr. {transfer.id} frå <a href="{cfg:site_url}">{cfg:site_name}</a>, og ho er ikkje lenger tilgjengeleg for nedlasting.
</p>

<p>
    Med venleg helsing<br />
    {cfg:site_name}
</p>
