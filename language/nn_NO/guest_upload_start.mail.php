<?php 
// WARNING, this is a read only file created by import scripts
// WARNING
// WARNING,  Changes made to this file will be clobbered
// WARNING
// WARNING,  Please make changes on poeditor instead of here
// 
// 
?>
subject: Gjesteopplastaren byrja å laste opp filer

{alternative:plain}

Hei

Gjesteopplastaren nedanfor har byrja å laste opp filer med invitasjonen din:

Gjesteopplastar: {guest.email}
Invitasjonslenkje: {cfg:site_url}?s=upload&vid={guest.token}

Invitasjonen er tilgjengeleg til {date:guest.expires} og vert deretter sletta automatisk.

Med venleg helsing
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    Gjesteopplastaren nedanfor har byrja å laste opp filer med invitasjonen din:
</p>

<table rules="rows">
    <thead>
        <tr>
            <th colspan="2">Invitasjonsdetaljar</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>Gjesteopplastar</td>
            <td><a href="mailto:{guest.email}">{guest.email}</a></td>
        </tr>
        <tr>
            <td>Invitasjonslenkje</td>
            <td><a href="{cfg:site_url}?s=upload&vid={guest.token}">{cfg:site_url}?s=upload&vid={guest.token}</a></td>
        </tr>
        <tr>
            <td>Gyldig til</td>
            <td>{date:guest.expires}</td>
        </tr>
    </tbody>
</table>

<p>
    Med venleg helsing<br />
    {cfg:site_name}
</p>
