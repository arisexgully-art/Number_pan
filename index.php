<?php
error_reporting(0);
date_default_timezone_set('Asia/Kolkata');

$config = [
    'user' => 'sujay00', 
    'pass' => 'sujay00', 
    'base_url' => 'http://51.89.99.105/NumberPanel',
    // Railway-te shudhu /tmp folder-e write kora jay
    'cookie_file' => '/tmp/cookie_railway.txt',
    'api_token' => 'hYuwoskkkaw28kss' 
];

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$data = fetch_sms($config);

if ($data !== null) {
    echo json_encode([
        "status" => "success",
        "total" => count($data),
        "data" => $data
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode([
        "status" => "error",
        "total" => 0,
        "data" => [],
        "msg" => "Login failed or No Data found"
    ]);
}

function fetch_sms($cfg) {
    
    // 1. GET LOGIN PAGE
    $login_url = $cfg['base_url'] . "/login";
    $html = req($login_url, 'GET', [], $cfg);
    
    $math = 10;
    if (preg_match('/(\d+)\s*[\+\*]\s*(\d+)/', $html, $m)) {
        $math = intval($m[1]) + intval($m[2]);
    }

    $post = [
        'username' => $cfg['user'],
        'password' => $cfg['pass'],
        'capt' => $math
    ];
    
    // Login
    req($cfg['base_url'] . "/signin", 'POST', $post, $cfg, $login_url);
    
    // 2. FIND SESSION KEY
    $stats_url = $cfg['base_url'] . "/client/SMSCDRStats";
    $stats_html = req($stats_url, 'GET', [], $cfg, $login_url);
    
    $sesskey = '';
    if (preg_match('/sesskey\s*[:=]\s*["\']([^"\']+)["\']/', $stats_html, $m)) {
        $sesskey = $m[1];
    } elseif (preg_match('/sesskey=([a-zA-Z0-9=]+)/', $stats_html, $m)) {
        $sesskey = $m[1];
    }

    if (!$sesskey) return null;

    // 3. FETCH DATA
    $d1 = isset($_GET['dt1']) ? $_GET['dt1'] : date('Y-m-d 00:00:00');
    $d2 = isset($_GET['dt2']) ? $_GET['dt2'] : date('Y-m-d 23:59:59');
    $lim = isset($_GET['records']) ? intval($_GET['records']) : 25;
    
    $params = [
        'fdate1' => $d1,
        'fdate2' => $d2,
        'frange' => '', 'fnum' => '', 'fcli' => '',
        'fgdate' => '', 'fgmonth' => '', 'fgrange' => '', 'fgnumber' => '', 'fgcli' => '', 'fg' => '0',
        'sesskey' => $sesskey, 
        'sEcho' => 1,
        'iDisplayLength' => $lim,
        'iSortCol_0' => 0,
        'sSortDir_0' => 'desc'
    ];
    
    $api_url = $cfg['base_url'] . "/client/res/data_smscdr.php?" . http_build_query($params);
    
    // Headers must include X-Requested-With
    $headers = ["X-Requested-With: XMLHttpRequest"];
    $json = req($api_url, 'GET', [], $cfg, $stats_url, $headers);
    
    // 4. PARSE DATA
    $data = json_decode($json, true);
    $out = [];

    if (isset($data['aaData'])) {
        foreach ($data['aaData'] as $row) {
            // Index Mapping Checked: [4] is Message
            $msg_text = strip_tags($row[4]); 
            
            // Filters
            $fnum = isset($_GET['filternum']) ? $_GET['filternum'] : '';
            $fcli = isset($_GET['filtercli']) ? $_GET['filtercli'] : '';
            
            if ($fnum && strpos($row[2], $fnum) === false) continue;
            if ($fcli && stripos($row[3], $fcli) === false) continue;

            $out[] = [
                "dt" => $row[0],
                "num" => $row[2],
                "cli" => $row[3],
                "message" => $msg_text,
                "payout" => $row[6]
            ];
        }
        
        usort($out, function($a, $b) {
            return strtotime($b['dt']) - strtotime($a['dt']);
        });
        
        return array_slice($out, 0, $lim);
    }
    
    return null;
}

function req($url, $method, $data, $cfg, $referer = null, $custom_headers = []) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cfg['cookie_file']);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cfg['cookie_file']);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Mobile Safari/537.36");
    
    if ($referer) curl_setopt($ch, CURLOPT_REFERER, $referer);
    if (!empty($custom_headers)) curl_setopt($ch, CURLOPT_HTTPHEADER, $custom_headers);
    
    if ($method == 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    
    return curl_exec($ch);
}
?>
