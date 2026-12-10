<?php 
// WARNING, this is a read only file created by import scripts
// WARNING
// WARNING,  Changes made to this file will be clobbered
// WARNING
// WARNING,  Please make changes on poeditor instead of here
// 
// 
?>
subject: Rapport om {if:target.type == "Transfer"}overføring{endif}{if:target.type == "File"}fil{endif}{if:target.type == "Recipient"}mottaker{endif} nr. {target.id}

{alternative:plain}

Hei

Rapporten er vedlagt denne e-posten.

Med vennlig hilsen
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    Rapporten er vedlagt denne e-posten.
</p>

<p>Med vennlig hilsen<br/>
{cfg:site_name}</p>
