<?php
declare(strict_types=1);

function readinessMailHtml(array $report, bool $en, string $privacy, ?string $confirm): string {
    $escape = static fn(string $text) => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $t = static fn(string $de,string $english) => $en ? $english : $de;
    $link = static fn(string $url,string $label) => '<a style="color:#a30060;font-weight:600" href="'.$escape($url).'">'.$escape($label).'</a>';
    $headings = $en ? ['Established','Pilot','Not yet','Unknown'] : ['Etabliert','Pilot','Noch nicht','Offen'];
    $table = '<table style="width:100%;border-collapse:collapse;font-size:12px;line-height:1.35"><thead><tr><th></th>';
    foreach ($headings as $label) $table .= '<th scope="col" style="padding:6px 2px">'.$label.'</th>';
    $table .= '</tr></thead><tbody>';
    foreach ($report['topics'] as $row) {
        $table .= '<tr style="border-top:1px solid #e6e1e4"><th scope="row" style="text-align:left;padding:9px 0;font-weight:400">'.$escape($row['name']).'</th>';
        foreach (['yes','partial','no','unknown'] as $key) {
            $value = $row[$key];
            $table .= '<td align="center" style="color:'.($value?'#292329':'#8c878c').'">'.$value.'</td>';
        }
        $table .= '</tr>';
    }
    $table .= '</tbody></table>';
    $html = '<!doctype html><html lang="'.($en?'en':'de').'"><body style="margin:0;color:#201a20;font:16px/1.55 Arial,sans-serif"><div style="max-width:560px;margin:auto;padding:26px 16px">'
        .'<strong style="font-size:20px">ECTRO Academy</strong><p style="font-size:13px;margin:0">Human learning. Organisational intelligence.</p>'
        .'<h1 style="font-size:26px;margin:32px 0 4px">'.$t('Ihr AI Readiness Check','Your AI Readiness Check').'</h1>'
        .'<strong style="font-size:40px;color:#b2026c">'.$escape($report['range']).' <span style="font-size:18px">/ 7</span></strong>'
        .'<p>'.$escape($report['summary']).'</p><h2 style="font-size:21px">'.$t('Ihre nächsten Schritte','Next steps').'</h2><ol style="padding-left:22px">';
    foreach ($report['actions'] as $action) $html .= '<li style="margin-bottom:10px">'.$escape($action).'</li>';
    $html .= '</ol><h2 style="font-size:21px">'.$t('Ihr Profil','Your profile').'</h2>'.$table
        .'<p style="font-size:13px">'.$escape($report['method']).'</p>'
        .'<h2 style="font-size:21px">'.$t('Passendes Format','Suggested format').'</h2><p>'.$escape($report['offer']).'</p>';
    if ($confirm) {
        $html .= '<p>'.$t('Sie möchten mit uns über passende Angebote sprechen? Bestätigen Sie Ihre Anfrage innerhalb von 24 Stunden.','Would you like to discuss suitable programmes? Confirm your request within 24 hours.').'</p><p>'
            .$link($confirm,$t('Kontaktanfrage bestätigen','Confirm contact request')).'</p>';
    }
    return $html.'<hr style="border:0;border-top:1px solid #e6e1e4;margin-top:32px"><p style="font-size:13px">intelligence GmbH · Grafenberger Allee 128 · 40237 Düsseldorf<br>'
        .$link($privacy,$t('Datenschutz','Privacy')).' · '.$link('mailto:'.ACADEMY_CONTACT,ACADEMY_CONTACT).'</p></div></body></html>';
}
