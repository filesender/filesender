<?php 
// WARNING, this is a read only file created by import scripts
// WARNING
// WARNING,  Changes made to this file will be clobbered
// WARNING
// WARNING,  Please make changes on poeditor instead of here
// 
// 
?>
subject: Gjesteopplasteren begynte å laste opp filer

{alternative:plain}

Hei

Gjesteopplasteren nedenfor har begynt å laste opp filer med invitasjonen din:

Gjesteopplaster: {guest.email}
Invitasjonslenke: {cfg:site_url}?s=upload&vid={guest.token}

Invitasjonen er tilgjengelig til {date:guest.expires} og blir deretter slettet automatisk.

Med vennlig hilsen
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    Gjesteopplasteren nedenfor har begynt å laste opp filer med invitasjonen din:
</p>

<table rules="rows">
    <thead>
        <tr>
            <th colspan="2">Invitasjonsdetaljer</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>Gjesteopplaster</td>
            <td><a href="mailto:{guest.email}">{guest.email}</a></td>
        </tr>
        <tr>
            <td>Invitasjonslenke</td>
            <td><a href="{cfg:site_url}?s=upload&vid={guest.token}">{cfg:site_url}?s=upload&vid={guest.token}</a></td>
        </tr>
        <tr>
            <td>Gyldig til</td>
            <td>{date:guest.expires}</td>
        </tr>
    </tbody>
</table>

<p>
    Med vennlig hilsen<br />
    {cfg:site_name}
</p>
