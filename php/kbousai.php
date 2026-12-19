<?php
// 防災AIチャット (kbousai) の公開入口（PHP だけのレンタルサーバーに置く）。
// kbousai を動かしているサーバー :18393 への透過プロキシ。UIは相対パス(api/...)なので
// /kbousai.php/ (末尾スラッシュ) を起点に PATH_INFO で中継する。
// バックエンドURLは同ディレクトリの kbousai_config.php で定義する(リポジトリには含めない)
//   <?php define('KBOUSAI_BACKEND', 'http://あなたのサーバー:18393');
//   任意: define('KBOUSAI_TRACK_JS', '<script>…</script>');  … HTML の </head> 直前に差し込む計測タグ（無ければ何もしない）
$__cfg = __DIR__ . '/kbousai_config.php';
if (is_file($__cfg)) { require_once $__cfg; }
$BACKEND = defined('KBOUSAI_BACKEND') ? KBOUSAI_BACKEND : 'http://127.0.0.1:18393';

// /kbousai.php → /kbousai.php/ へ(相対URL解決のため)
if (!isset($_SERVER['PATH_INFO']) || $_SERVER['PATH_INFO'] === '') {
    if (substr($_SERVER['REQUEST_URI'], -1) !== '/' && strpos($_SERVER['REQUEST_URI'], '?') === false) {
        header('Location: /kbousai.php/', true, 302); exit;
    }
}
$path = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : '/';
$qs = isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : '';

// 電子書籍『ハザードマップと防災AIチャットボットを作って分かったこと』の案内（2026-12-19）。
// kurage.exbridge.jp で動いているときだけ出す。お客さまが自社のドメインに置いた版・proto などでは空を返す。
function kbook_box_html($where) {
    $host = strtolower((string)preg_replace('/:\d+$/', '', isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : ''));
    if ($host !== 'kurage.exbridge.jp') return '';
    $where = preg_replace('/[^a-z0-9]/', '', strtolower((string)$where));
    if ($where === '') $where = 'top';
    $u = 'https://www.exdirect.net/mind/hazardmap-bousai-ai#ref=kbousai-' . $where . '-book';
    return '<!-- kbook-box --><a href="' . htmlspecialchars($u, ENT_QUOTES, 'UTF-8') . '" class="kbook-box noprint" style="display:flex;gap:14px;align-items:center;max-width:1000px;margin:16px auto;padding:14px 16px;box-sizing:border-box;text-decoration:none;color:#1f2d38;border:2px solid #ecd9a6;border-radius:12px;background:#fffaf0;text-align:left">'
        . '<img src="https://www.exdirect.net/mind/pub/hazardmap-bousai-ai/cover.jpg" alt="電子書籍『ハザードマップと防災AIチャットボットを作って分かったこと』の表紙" width="72" height="115" loading="lazy" style="width:72px;height:auto;flex:none;border-radius:4px;box-shadow:0 2px 8px rgba(0,0,0,.15)">'
        . '<span style="display:block;min-width:0"><span style="display:block;font-size:12px;font-weight:700;color:#7a5a00">防災データの調査と提言の本</span>'
        . '<span style="display:block;font-size:17px;font-weight:800;line-height:1.45;color:#1f2d38;margin:2px 0 4px">ハザードマップと防災AIチャットボットを作って分かったこと</span>'
        . '<span style="display:block;font-size:13.5px;line-height:1.7;color:#33414d">国と自治体のオープンデータを API で集めてこのハザードマップや防災AIチャットのシステムを作り、市区町村の資料と突き合わせた記録です。国のデータが自治体の更新から遅れていることや、住所で引けない PDF のハザードマップなど、作って分かったことと、国と自治体への提言をまとめました。</span>'
        . '<span style="display:inline-block;margin-top:6px;font-size:13.5px;font-weight:700;color:#0b5d8f">本の中身を見る ▸</span></span></a><!-- /kbook-box -->';
}


$ch = curl_init($BACKEND . $path . $qs);
$headers = array('X-Forwarded-Proto: https', 'X-Forwarded-Host: ' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ''));
if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) { $headers[] = 'X-Forwarded-For: ' . $_SERVER['HTTP_X_FORWARDED_FOR']; }
elseif (!empty($_SERVER['REMOTE_ADDR'])) { $headers[] = 'X-Forwarded-For: ' . $_SERVER['REMOTE_ADDR']; }
// CSV一括判定(multipart)は Content-Type の boundary が要る。中継しないと FastAPI が file を受け取れない
if (!empty($_SERVER['CONTENT_TYPE']) && empty($_FILES)) { $headers[] = 'Content-Type: ' . $_SERVER['CONTENT_TYPE']; }
curl_setopt_array($ch, array(
    CURLOPT_CUSTOMREQUEST => $_SERVER['REQUEST_METHOD'],
    CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
    CURLOPT_HTTPHEADER => $headers, CURLOPT_ENCODING => '',
    CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => false,
));
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    if (!empty($_FILES)) {
        // multipart は php://input で読めない（PHP が $_FILES に展開してしまう）。CURLFile で組み直して送る
        $fields = $_POST;
        foreach ($_FILES as $k => $f) {
            if (isset($f['tmp_name']) && is_uploaded_file($f['tmp_name'])) {
                $fields[$k] = new CURLFile($f['tmp_name'], $f['type'] ? $f['type'] : 'application/octet-stream', $f['name']);
            }
        }
        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    } else {
        curl_setopt($ch, CURLOPT_POSTFIELDS, file_get_contents('php://input'));
    }
}
$res = curl_exec($ch);
if ($res === false) { http_response_code(502); header('Content-Type: text/plain; charset=utf-8');
    echo '防災AIチャットのバックエンドに接続できません'; exit; }
$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
curl_close($ch);
http_response_code($status);
foreach (explode("\r\n", substr($res, 0, $hsize)) as $h) {
    if (stripos($h, 'Content-Type:') === 0 || stripos($h, 'Cache-Control:') === 0 || stripos($h, 'Content-Disposition:') === 0) { header($h); }
}
// 計測タグは設定したときだけ HTML に差し込む
$body = substr($res, $hsize);
if (defined('KBOUSAI_TRACK_JS') && (stripos(implode('', headers_list()), 'text/html') !== false || stripos($body, '<!doctype html') === 0)) {
    // 再販パートナー募集の枠（中身は kurage_web/partner-bar.js。kurage.exbridge.jp 以外では何も出さない）
    $body = str_replace('</head>', KBOUSAI_TRACK_JS . '<script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>' . '</head>', $body);
}
// 電子書籍の案内（kurage.exbridge.jp だけ）。チャットと「この場所の情報」の下（導入版の案内の上）に
if (stripos(implode('', headers_list()), 'text/html') !== false || stripos($body, '<!doctype html') === 0) {
    $__seg = strtok(trim($path, '/'), '/');
    if (($__book = kbook_box_html($__seg === false ? 'top' : $__seg)) !== '') {
        $__p = strpos($body, '<section class="buy"');
        if ($__p === false) { $__p = strripos($body, '</main>'); }
        if ($__p !== false) { $body = substr_replace($body, $__book, $__p, 0); }
    }
}
echo $body;
