<?php 
// WARNING, this is a read only file created by import scripts
// WARNING
// WARNING,  Changes made to this file will be clobbered
// WARNING
// WARNING,  Please make changes on poeditor instead of here
// 
// 
?>
subject: {if:transfer.files>1}Filene er ikke lenger tilgjengelige{else}Filen er ikke lenger tilgjengelig{endif} for nedlasting
subject: {if:transfer.subject}(filer ikke lenger tilgjengelige) {transfer.subject}{endif}

{alternative:plain}

Hei

Avsenderen ({transfer.user_email}) har slettet overføring nr. {transfer.id} fra {cfg:site_name}, og den er ikke lenger tilgjengelig for nedlasting.

Med vennlig hilsen
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    Avsenderen (<a href="mailto:{transfer.user_email}">{transfer.user_email}</a>) har slettet overføring nr. {transfer.id} fra <a href="{cfg:site_url}">{cfg:site_name}</a>, og den er ikke lenger tilgjengelig for nedlasting.
</p>

<p>
    Med vennlig hilsen<br />
    {cfg:site_name}
</p>
