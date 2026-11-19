<?php
declare(strict_types=1);

/** Public chart ideas and snapshots only; private interactive layouts are not images. */
function tradingViewIdeaId(string $url): ?string
{
    $path=(string)parse_url($url,PHP_URL_PATH);
    return preg_match('~^/chart/[A-Za-z0-9._:-]+/([A-Za-z0-9]{8})(?:-[A-Za-z0-9_-]+)?/?$~D',$path,$match) ? $match[1] : null;
}

function tradingViewPublishedImageId(string $url): ?string
{
    $path=(string)parse_url($url,PHP_URL_PATH);
    return preg_match('~^/[A-Za-z0-9]/([A-Za-z0-9]{8})(?:_(?:big|mid|small|[0-9]+_[0-9]+))?\.png$~D',$path,$match) ? $match[1] : null;
}

/** Validate the input, every redirect, and every final image URL. */
function validateTradingViewUrl(string $url, bool $imageOnly = false): string
{
    $url=trim($url);
    if (strlen($url)>500 || preg_match('/[\x00-\x20\\\\]/',$url)) throw new InvalidArgumentException('请输入有效的 TradingView 图表链接。');
    $parts=parse_url($url);
    if (!$parts || strtolower($parts['scheme']??'')!=='https' || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port']!==443)) throw new InvalidArgumentException('图表仅支持 HTTPS TradingView 链接。');
    $host=strtolower($parts['host']??'');$path=$parts['path']??'/';
    $snapshot=$host==='s3.tradingview.com' && (preg_match('~^/snapshots/[a-zA-Z0-9_/-]+\.png$~D',$path) || tradingViewPublishedImageId($url)!==null);
    $page=!$imageOnly && in_array($host,['www.tradingview.com','tradingview.com'],true) && (preg_match('~^/x/[a-zA-Z0-9_-]+/?$~D',$path) || tradingViewIdeaId($url)!==null);
    if (!$snapshot && !$page) throw new InvalidArgumentException('支持 TradingView 公开图表观点 /chart/品种/观点编号-标题/、/x/ 快照及官方 PNG。私人图表布局请使用快照或上传截图。');
    return $url;
}

function resolveTvRedirect(string $location, string $current): string
{
    $location = trim($location);
    if (str_starts_with($location, '//')) {
        return 'https:' . $location;
    }
    if (str_starts_with($location, '/')) {
        return 'https://' . parse_url($current, PHP_URL_HOST) . $location;
    }
    if (preg_match('~^https://~i', $location)) {
        return $location;
    }
    throw new RuntimeException('TradingView 返回了不支持的跳转链接。');
}

/** Pin a public IPv4 after DNS resolution to prevent private-network requests. */
function tvPublicAddress(string $host): string
{
    $addresses = @gethostbynamel($host) ?: [];
    foreach ($addresses as $address) {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return $address;
        }
    }
    throw new RuntimeException('无法解析 TradingView 公网地址，请检查本地网络。');
}

function fetchTradingView(string $url, bool $imageOnly = false, ?float $deadline = null): string
{
    if (!extension_loaded('curl')) {
        throw new RuntimeException('请在 php.ini 中启用 cURL 扩展后重试。');
    }
    $deadline ??= microtime(true) + 45;
    for ($hop = 0; $hop < 4; $hop++) {
        $secondsLeft = (int) floor($deadline - microtime(true));
        if ($secondsLeft < 1) {
            throw new RuntimeException('TradingView 下载超过等待上限，请稍后重试。');
        }
        $url = validateTradingViewUrl($url, $imageOnly);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $isImage = $host === 's3.tradingview.com';
        $limit = $isImage ? 12 * 1024 * 1024 : 2 * 1024 * 1024;
        $body = '';
        $headers = [];
        $tooLarge = false;
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => min(20, $secondsLeft),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROXY => '',
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_RESOLVE => [$host . ':443:' . tvPublicAddress($host)],
            CURLOPT_USERAGENT => 'LocalExecutionJournal/1.0',
            CURLOPT_HTTPHEADER => ['Accept: ' . ($isImage ? 'image/png' : 'text/html')],
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge, $limit): int {
                if (strlen($body) + strlen($chunk) > $limit) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ] + curlTlsOptions());
        $success = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($tooLarge) {
            throw new RuntimeException('快照超过大小限制（PNG 最大 12 MB）。');
        }
        if ($success === false) {
            throw new RuntimeException('TradingView 下载失败或超时，请检查网络、PHP CA 证书或改用原图直链。');
        }
        if (in_array($status, [301, 302, 303, 307, 308], true) && isset($headers['location'])) {
            $url = resolveTvRedirect($headers['location'], $url);
            continue;
        }
        if ($status !== 200 || $body === '') {
            throw new RuntimeException('TradingView 快照不可访问，请确认链接公开有效，或粘贴 PNG 原图直链。');
        }
        return $body;
    }
    throw new RuntimeException('TradingView 跳转次数过多，请使用 PNG 原图直链。');
}

/** Collect only official chart PNGs; prefer a verified original over social thumbnails. */
function extractTvImageCandidates(string $html, ?string $pageUrl=null): array
{
    if (!class_exists(DOMDocument::class)) throw new RuntimeException('请启用 PHP DOM 扩展以解析 TradingView 分享页面。');
    $dom=new DOMDocument();$previous=libxml_use_internal_errors(true);$images=[];
    $pageId=$pageUrl===null?null:tradingViewIdeaId($pageUrl);
    $plain=str_replace(['\\/','\\u002F'],['/','/'],$html);
    try {
        $dom->loadHTML($html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        foreach ($dom->getElementsByTagName('meta') as $meta) {
            $key=strtolower($meta->getAttribute('property')?:$meta->getAttribute('name'));
            if (!in_array($key,['og:image','og:image:secure_url','twitter:image','twitter:image:src'],true)) continue;
            try {$url=validateTradingViewUrl(html_entity_decode($meta->getAttribute('content'),ENT_QUOTES|ENT_HTML5,'UTF-8'),true);} catch(InvalidArgumentException) {continue;}
            $id=tradingViewPublishedImageId($url);
            if ($pageId!==null && $id!==null && $pageId!==$id) continue;
            if ($id!==null) {
                $original='https://s3.tradingview.com/'.strtolower($id[0]).'/'.$id.'.png';
                if ($pageId===$id || str_contains($plain,$original)) $images[]=$original;
            }
            $images[]=$url;
        }
    } finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
    preg_match_all('~https://s3\.tradingview\.com/(?:snapshots/[a-zA-Z0-9_/-]+|[A-Za-z0-9]/[A-Za-z0-9]{8}(?:_(?:big|mid|small|[0-9]+_[0-9]+))?)\.png~',$plain,$matches);
    foreach ($matches[0] as $url) {
        try {$url=validateTradingViewUrl($url,true);}catch(InvalidArgumentException){continue;}
        $id=tradingViewPublishedImageId($url);
        if ($pageId!==null && $id!==null && $pageId!==$id)continue;
        $images[]=$url;
    }
    $images=array_values(array_unique($images));
    if (!$images) throw new RuntimeException('页面未找到可下载的 TradingView 图表，请使用快照链接或上传截图。');
    return $images;
}

function extractTvImageUrl(string $html): string
{
    return extractTvImageCandidates($html)[0];
}

function archiveTradingView(string $url): string
{
    $url=validateTradingViewUrl($url);$deadline=microtime(true)+45;$images=[];$lastError=null;
    try {
        $data=fetchTradingView($url,false,$deadline);
        if (str_starts_with($data,"\x89PNG\r\n\x1a\n")) return persistArchivePng($data);
        $images=extractTvImageCandidates($data,$url);
    } catch(RuntimeException $error) {$lastError=$error;}
    $host=strtolower((string)parse_url($url,PHP_URL_HOST));
    if (in_array($host,['www.tradingview.com','tradingview.com'],true)) {
        $id=tradingViewIdeaId($url);
        if ($id!==null) array_unshift($images,'https://s3.tradingview.com/'.strtolower($id[0]).'/'.$id.'.png');
        elseif (preg_match('~^/x/([A-Za-z0-9_-]+)/?$~D',(string)parse_url($url,PHP_URL_PATH),$match)) $images[]='https://s3.tradingview.com/snapshots/'.strtolower($match[1][0]).'/'.$match[1].'.png';
    }
    foreach (array_unique($images) as $imageUrl) {
        try {return persistArchivePng(fetchTradingView($imageUrl,true,$deadline));}
        catch(RuntimeException $error){$lastError=$error;}
    }
    throw $lastError??new RuntimeException('无法获取图表原图，请改用 TradingView 快照或上传截图。');
}

/** Preserve PNG bytes and their original resolution, including alpha. */
function persistArchivePng(string $data): string
{
    $info = @getimagesizefromstring($data);
    if (!str_starts_with($data, "\x89PNG\r\n\x1a\n") || !$info || $info[2] !== IMAGETYPE_PNG
        || $info[0] < 100 || $info[1] < 100 || $info[0] > 16000 || $info[1] > 16000
        || $info[0] * $info[1] > 60_000_000 || strlen($data) > 12 * 1024 * 1024) {
        throw new RuntimeException('下载内容不是有效的高清 PNG 图表，未保存此交易。');
    }
    if (!is_dir(UPLOAD_DIR) && !@mkdir(UPLOAD_DIR, 0750, true) && !is_dir(UPLOAD_DIR)) {
        throw new RuntimeException('无法创建 uploads 目录，请检查本地写入权限。');
    }
    if (!is_file(UPLOAD_DIR . '/.htaccess')) {
        @file_put_contents(UPLOAD_DIR . '/.htaccess', "Options -Indexes\n<FilesMatch \"(?i)\\.(php[0-9]?|phtml|phar|cgi|pl|sh)$\">\nRequire all denied\n</FilesMatch>\n");
    }
    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(12)) . '.png';
    $temporary = @tempnam(UPLOAD_DIR, 'download_');
    if (!$temporary) {
        throw new RuntimeException('uploads 目录不可写，截图未保存。');
    }
    try {
        if (@file_put_contents($temporary, $data, LOCK_EX) !== strlen($data)
            || !@rename($temporary, UPLOAD_DIR . '/' . $filename)) {
            throw new RuntimeException('截图存档失败，请检查 uploads 目录权限和磁盘空间。');
        }
    } finally {
        if (is_file($temporary)) {
            @unlink($temporary);
        }
    }
    return 'uploads/' . $filename;
}

/** Reject overlarge GD decodes before PHP can exhaust its configured memory. */
function screenshotDecodeFitsMemory(int $pixels, int $sourceBytes): bool
{
    $limit = trim((string) ini_get('memory_limit'));
    if ($limit === '' || $limit === '-1') {
        return true;
    }
    if (!preg_match('/^(\d+)\s*([KMG]?)$/iD', $limit, $match)) {
        return false;
    }
    $scale = ['' => 1, 'K' => 1024, 'M' => 1024 ** 2, 'G' => 1024 ** 3];
    $available = (int) $match[1] * $scale[strtoupper($match[2])] - memory_get_usage(true);
    return $pixels * 8 + $sourceBytes * 2 + 20 * 1024 * 1024 < $available;
}

/** Actual PHP multipart uploads only; original file names and extensions are ignored. */
function archiveUploadedScreenshot(array $file): string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($error)) {
        throw new InvalidArgumentException('请一次选择一张截图。');
    }
    if ($error !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => '截图超过 PHP 上传限制，请减小文件或调整 php.ini 的 upload_max_filesize 和 post_max_size。',
            UPLOAD_ERR_FORM_SIZE => '截图超过上传大小限制，请选择不超过 12 MB 的文件。',
            UPLOAD_ERR_PARTIAL => '截图未完整上传，请重新选择文件后提交。',
            UPLOAD_ERR_NO_FILE => '请选择需要归档的截图。',
            UPLOAD_ERR_NO_TMP_DIR => 'PHP 临时上传目录不可用，请检查本机 PHP 配置。',
            UPLOAD_ERR_CANT_WRITE => 'PHP 无法写入临时截图，请检查本机磁盘和目录权限。',
            UPLOAD_ERR_EXTENSION => '截图上传被 PHP 扩展中断，请检查本机 PHP 配置。',
        ];
        throw new RuntimeException($messages[$error] ?? '截图上传失败，请重新选择文件后提交。');
    }
    $temporary = $file['tmp_name'] ?? null;
    if (!is_string($temporary) || !is_uploaded_file($temporary)) {
        throw new InvalidArgumentException('截图上传来源无效，请使用页面的上传控件。');
    }
    $size = @filesize($temporary);
    if (!is_int($size) || $size < 1 || $size > 12 * 1024 * 1024) {
        throw new InvalidArgumentException('截图必须大于 0 字节且不超过 12 MB。');
    }
    $bytes = @file_get_contents($temporary, false, null, 0, 12 * 1024 * 1024 + 1);
    if (!is_string($bytes) || strlen($bytes) !== $size || strlen($bytes) > 12 * 1024 * 1024) {
        throw new RuntimeException('无法完整读取已上传的截图，请重新提交。');
    }
    $info = @getimagesizefromstring($bytes);
    $supported = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_WEBP => 'image/webp'];
    if (!$info || !isset($supported[$info[2]])
        || $info[0] < 100 || $info[1] < 100 || $info[0] > 16000 || $info[1] > 16000
        || $info[0] * $info[1] > 60_000_000) {
        throw new InvalidArgumentException('请上传有效的 PNG、JPEG 或 WebP 图表截图，尺寸至少为 100 × 100 像素。');
    }
    $mime = $info['mime'] ?? '';
    if (class_exists(finfo::class)) {
        $detector = new finfo(FILEINFO_MIME_TYPE);
        $mime = $detector->buffer($bytes);
    }
    if ($mime !== $supported[$info[2]]) {
        throw new InvalidArgumentException('截图内容与图片格式不匹配，请重新导出图片。');
    }
    if ($info[2] === IMAGETYPE_PNG) {
        return persistArchivePng($bytes);
    }
    if (!extension_loaded('gd') || !function_exists('imagecreatefromstring')) {
        throw new RuntimeException('JPEG / WebP 截图需要启用 PHP GD 扩展；也可以改为上传 PNG。');
    }
    if (!screenshotDecodeFitsMemory($info[0] * $info[1], $size)) {
        throw new RuntimeException('截图解码所需内存超过 PHP 限制，请减小分辨率或改为上传 PNG。');
    }
    $decoded = @imagecreatefromstring($bytes);
    if ($decoded === false) {
        throw new InvalidArgumentException('截图解码失败，请重新导出图片，或使用 PNG 格式。');
    }
    try {
        imagealphablending($decoded, false);
        imagesavealpha($decoded, true);
        ob_start();
        try {
            if (!@imagepng($decoded, null, 6)) {
                throw new RuntimeException('无法将截图转换为 PNG，请改为上传 PNG 文件。');
            }
            $png = ob_get_contents();
        } finally {
            ob_end_clean();
        }
    } finally {
        imagedestroy($decoded);
    }
    if (!is_string($png) || strlen($png) > 12 * 1024 * 1024) {
        throw new RuntimeException('转换后的 PNG 超过 12 MB，请减小截图分辨率后重试。');
    }
    return persistArchivePng($png);
}
