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

Overføring nr. {transfer.id} er utløpt og er ikke lenger tilgjengelig for nedlasting.

Med vennlig hilsen
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    Overføring nr. {transfer.id} er utløpt og er ikke lenger tilgjengelig for nedlasting.
</p>

<p>
    Med vennlig hilsen<br />
    {cfg:site_name}
</p>
