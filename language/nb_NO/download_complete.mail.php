<?php 
// WARNING, this is a read only file created by import scripts
// WARNING
// WARNING,  Changes made to this file will be clobbered
// WARNING
// WARNING,  Please make changes on poeditor instead of here
// 
// 
?>
subject: Nedlasting fullført

{alternative:plain}

Hei

Nedlastingen av {if:files>1}filene{else}filen{endif} nedenfor er fullført:

{if:files>1}{each:files as file}
  - {file.path} ({size:file.size})
{endeach}{else}
{files.first().path} ({size:files.first().size})
{endif}

Med vennlig hilsen
{cfg:site_name}

{alternative:html}

<p>
    Hei
</p>

<p>
    Nedlastingen av {if:files>1}filene{else}filen{endif} nedenfor er fullført:
</p>

<p>
    {if:files>1}
    <ul>
        {each:files as file}
            <li>{file.path} ({size:file.size})</li>
        {endeach}
    </ul>
    {else}
    {files.first().path} ({size:files.first().size})
    {endif}
</p>

<p>
    Med vennlig hilsen<br />
    {cfg:site_name}
</p>
