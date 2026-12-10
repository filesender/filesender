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

Overføring nr. {transfer.id} har gått ut og er ikkje lenger tilgjengeleg for nedlasting.

Med venleg helsing
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    Overføring nr. {transfer.id} har gått ut og er ikkje lenger tilgjengeleg for nedlasting.
</p>

<p>
    Med venleg helsing<br />
    {cfg:site_name}
</p>
