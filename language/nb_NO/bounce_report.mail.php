<?php 
// WARNING, this is a read only file created by import scripts
// WARNING
// WARNING,  Changes made to this file will be clobbered
// WARNING
// WARNING,  Please make changes on poeditor instead of here
// 
// 
?>
subject: Melding ble ikke levert

{alternative:plain}

Hei

En eller flere av mottakerne klarte ikke å motta meldingen(e) fra deg:

{each:bounces as bounce}
{if:bounce.target_type=="Recipient"}
  - Overføring nr. {bounce.target.transfer.id} mottaker {bounce.target.email} den {datetime:bounce.date} ({bounce.target.transfer.link})
{endif}{if:bounce.target_type=="Guest"}
  - Gjesteopplaster {bounce.target.email} den {datetime:bounce.date}
{endif}
{endeach}

Flere detaljer er tilgjengelige på {cfg:site_url}

Med vennlig hilsen
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    En eller flere av mottakerne klarte ikke å motta meldingen(e) fra deg:
</p>

<ul>
{each:bounces as bounce}
    <li>
    {if:bounce.target_type=="Recipient"}
        <a href="{bounce.target.transfer.link}">Overføring nr. {bounce.target.transfer.id}</a> mottaker {bounce.target.email} den {datetime:bounce.date}
    {endif}{if:bounce.target_type=="Guest"}
        Gjesteopplaster {bounce.target.email} den {datetime:bounce.date}
    {endif}
    </li>
{endeach}
</ul>

<p>
    Flere detaljer er tilgjengelige på <a href="{cfg:site_url}">{cfg:site_url}</a>
</p>

<p>
    Med vennlig hilsen<br />
    {cfg:site_name}
</p>
