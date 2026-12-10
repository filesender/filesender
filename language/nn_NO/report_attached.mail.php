<?php 
// WARNING, this is a read only file created by import scripts
// WARNING
// WARNING,  Changes made to this file will be clobbered
// WARNING
// WARNING,  Please make changes on poeditor instead of here
// 
// 
?>
subject: Rapport om {if:target.type == "Transfer"}overføring{endif}{if:target.type == "File"}fil{endif}{if:target.type == "Recipient"}mottakar{endif} nr. {target.id}

{alternative:plain}

Hei

Rapporten ligg ved denne e-posten.

Med venleg helsing
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    Rapporten ligg ved denne e-posten.
</p>

<p>Med venleg helsing<br/>
{cfg:site_name}</p>
