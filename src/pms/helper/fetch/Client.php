<?php

namespace pms\helper\fetch;


class Client
{

    const UA_WIN_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/84.0.4147.89 Safari/537.36';
    const UA_MAC_CHROME = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_13_4) AppleWebKit/605.1.15 (KHTML, like Gecko) MicroMessenger/6.5.2.501';
    const UA_ANDROID_CHROME = 'Mozilla/5.0 (Linux; Android 8.0.0; SM-G955U Build/R16NW) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/138.0.0.0 Mobile Safari/537.36';
    const UA_ANDROID_WECHAT = 'Mozilla/5.0 (Linux; Android 6.0; Nexus 5 Build/MRA58N) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/75.0.3770.142 Mobile Safari/537.36 MicroMessenger/8.0.5';
    const UA_HARMONY_WECHAT = 'Mozilla/5.0 (Phone; OpenHarmony 5.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/114.0.0.0 Safari/537.36 ArkWeb/4.1.6.1 Mobile HuaweiBrowser/5.0.4.303 MicroMessenger/8.0.5';
    const UA_IOS_CHROME = 'Mozilla/5.0 (iPhone; CPU iPhone OS 16_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.6 Mobile/15E148 Safari/604.1';
    const UA_IOS_WECHAT = 'Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.0 Mobile/15E148 Safari/604.1 MicroMessenger/8.0.5';

    /**
     * CURL 连接句柄
     * @var \CurlHandle|false
     */
    protected \CurlHandle|false $handler;

    protected array $options = array(
        CURLOPT_RETURNTRANSFER => 1,
        CURLOPT_HEADER => 0,
        CURLOPT_FOLLOWLOCATION => 1,
        // 支持gzip
        CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => self::UA_WIN_CHROME,
        CURLOPT_AUTOREFERER => 1,
        CURLOPT_CONNECTTIMEOUT => 120,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_SSL_VERIFYPEER => 0,
        CURLOPT_SSL_VERIFYHOST => 0,
        // TCP 保活：长时间无数据的等待（如上游生成耗时）期间保持连接并探测断链，与 curl 命令行默认行为一致
        CURLOPT_TCP_KEEPALIVE => 1,
        CURLOPT_TCP_KEEPIDLE => 30,
        CURLOPT_TCP_KEEPINTVL => 15,
    );


    public function __construct(){
        $this->handler = curl_init();
    }

    public function __destruct()
    {
        curl_close($this->handler);
    }


    public function addOptions(array|int $option, mixed $value = null): static
    {
        if($value !== null && !is_array($option)){
            $this->options[$option] = $value;
        }else{
            $this->options = array_merge($this->options, [$option=>$value]);
        }
        return $this;
    }

    /**
     * 设置请求地址
     * @param string $uri
     * @return static
     */
    public function setUrl(string $uri): static
    {
        $this->options[CURLOPT_URL] = $uri;
        return $this;
    }

    public function setMethod(string $method): static
    {
        $method = strtoupper($method);
        $this->options[CURLOPT_CUSTOMREQUEST] = $method;
        return $this;
    }

    public function setData(mixed $data){
        $method = strtoupper($this->options[CURLOPT_CUSTOMREQUEST]);
        switch ($method) {
            case "GET":
                if (is_array($data) || is_object($data)) {
                    $params = http_build_query($data);
                } else {
                    $params = $data;
                }
                if(!empty($params)){
                    $url = $this->options[CURLOPT_URL];
                    if (!str_contains($url, "?")) {
                        $this->options[CURLOPT_URL] = $url . "?" . $params;
                    } else {
                        $this->options[CURLOPT_URL] = $url . "&" . $params;
                    }
                }
                break;
            case "POST":
                $this->options[CURLOPT_POST] = 1;
                $this->options[CURLOPT_POSTFIELDS] = $data;
                break;
            case "HEAD":
                $this->options[CURLOPT_HEADER] = 1;
                break;
        }
        return $this;
    }

    /**
     * 设置请求头
     * @param array|string $header
     * @param mixed|null $value
     * @return static
     */
    public function addHeader(array|string $header,mixed $value=null): static
    {
        $oldHeader = $this->options[CURLOPT_HTTPHEADER] ?? [];
        if($value === null){
            if(is_array($header)){
                $this->options[CURLOPT_HTTPHEADER] = [
                    ...$oldHeader,
                    ...$header
                ];
            }
        }else{
            $oldHeader[] = "$header:$value";
            $this->options[CURLOPT_HTTPHEADER] = $oldHeader;
        }
        return $this;
    }

    /**
     * 设置Cookie
     * @param array|string $cookie
     * @param mixed|null $value
     * @return static
     */
    public function addCookie(array|string $cookie,mixed $value=null): static
    {
        $oldCookie = $this->options[CURLOPT_COOKIE] ?? [];
        if($value === null){
            if(is_array($cookie)){
                $this->options[CURLOPT_COOKIE] = [
                    ...$oldCookie,
                    ...$cookie
                ];
            }
        }else{
            $oldHeader[] = $cookie;
            $this->options[CURLOPT_COOKIE] = $oldHeader;
        }
        return $this;
    }

    /**
     * 设置超时时间
     * @param int $timeout
     * @return static
     */
    public function setTimeout(int $timeout): static
    {
        $this->options[CURLOPT_TIMEOUT] = $timeout;
        return $this;
    }


    /**
     * 设置在HTTP请求头中"Referer: "的内容。
     * @param string $referer
     * @return static
     */
    public function setReferer(string $referer): static
    {
        $this->options[CURLOPT_REFERER] = $referer;
        return $this;
    }

    /**
     * @param string $userAgent
     * @return static
     */
    public function setUserAgent(string $userAgent): static
    {
        $this->options[CURLOPT_USERAGENT] = $userAgent;
        return $this;
    }


    /**
     * 按请求信封生成客户端；stream 模式须再调用 onChunk、onSse，download 模式须再调用 saveTo，
     * 请求体引用本地文件槽位时须再调用 attach。
     * @param Envelope $envelope 请求信封
     * @return static
     */
    public static function fromEnvelope(Envelope $envelope): static
    {
        $client = new static();
        $client->responseDeclaration = $envelope->response;
        $request = $envelope->request;
        $client->options = array_replace($client->options, [
            CURLOPT_URL => $envelope->fullUrl(),
            CURLOPT_CUSTOMREQUEST => $request['method'],
            CURLOPT_TIMEOUT => $request['timeout'],
            CURLOPT_CONNECTTIMEOUT => $request['connect_timeout'],
            CURLOPT_FOLLOWLOCATION => $request['options']['follow_redirects'] ? 1 : 0,
            CURLOPT_MAXREDIRS => $request['options']['max_redirects'],
            CURLOPT_SSL_VERIFYPEER => $request['options']['verify_tls'] ? 1 : 0,
            CURLOPT_SSL_VERIFYHOST => $request['options']['verify_tls'] ? 2 : 0,
            CURLOPT_TCP_KEEPALIVE => $request['options']['tcp_keepalive'] ? 1 : 0,
        ]);
        if ($request['method'] === 'HEAD') {
            $client->options[CURLOPT_NOBODY] = 1;
        }
        if (!$request['options']['compressed']) {
            unset($client->options[CURLOPT_ENCODING]);
        }
        if ($request['options']['http_version'] !== null) {
            $client->options[CURLOPT_HTTP_VERSION] = match ($request['options']['http_version']) {
                '1.0' => CURL_HTTP_VERSION_1_0,
                '1.1' => CURL_HTTP_VERSION_1_1,
                '2' => CURL_HTTP_VERSION_2_0,
            };
        }
        if ($request['options']['proxy'] !== null) {
            $client->options[CURLOPT_PROXY] = $request['options']['proxy'];
        }
        if ($request['options']['user_agent'] !== null) {
            $client->options[CURLOPT_USERAGENT] = $request['options']['user_agent'];
        }
        if ($request['options']['referer'] !== null) {
            $client->options[CURLOPT_REFERER] = $request['options']['referer'];
        }

        $headers = $request['headers'];
        $declared = array_change_key_case($headers);
        $body = $request['body'];
        if ($body !== null) {
            $contentType = match ($body['type']) {
                'json' => 'application/json',
                'form' => 'application/x-www-form-urlencoded',
                'text' => 'text/plain; charset=utf-8',
                'binary' => $body['mime'],
                'multipart' => 'multipart/form-data; boundary=' . ($client->boundary = bin2hex(random_bytes(16))),
            };
            if (!isset($declared['content-type'])) {
                $headers['Content-Type'] = [$contentType];
            }
            match ($body['type']) {
                'json' => $client->options[CURLOPT_POSTFIELDS] = json_encode($body['content'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'form' => $client->options[CURLOPT_POSTFIELDS] = self::formBody($body['content']),
                'text' => $client->options[CURLOPT_POSTFIELDS] = $body['content'],
                'binary', 'multipart' => $client->upload = $body,
            };
            if ($client->upload !== null) {
                // 上传由读取回调分段发送，不等待 100-continue。
                $headers['Expect'] = [''];
                $client->slots = array_fill_keys($envelope->slots(), null);
            }
        }
        $lines = [];
        foreach ($headers as $name => $values) {
            foreach ($values as $value) {
                $lines[] = $value === '' ? $name . ':' : $name . ': ' . $value;
            }
        }
        $client->options[CURLOPT_HTTPHEADER] = $lines;
        return $client;
    }

    /**
     * stream 模式按收到的原始数据块回调。
     * @param callable(string): void $onChunk
     * @return static
     */
    public function onChunk(callable $onChunk): static
    {
        $this->assertStreamFormat('raw');
        $this->options[CURLOPT_WRITEFUNCTION] = static function ($curl, string $chunk) use ($onChunk): int {
            $onChunk($chunk);
            return strlen($chunk);
        };
        return $this;
    }

    /**
     * stream 模式按 SSE 事件回调：事件名与 data 原文，多行 data 以换行连接；响应体原文同时保留在 Response。
     * @param callable(string, string): void $onEvent
     * @return static
     */
    public function onSse(callable $onEvent): static
    {
        $this->assertStreamFormat('sse');
        $buffer = '';
        $event = '';
        $data = [];
        $this->streamBody = '';
        $dispatch = static function (string $line) use (&$event, &$data, $onEvent): void {
            if ($line === '') {
                if ($data !== []) {
                    $onEvent($event, implode("\n", $data));
                }
                $event = '';
                $data = [];
            } elseif (str_starts_with($line, 'event:')) {
                $event = trim(substr($line, 6));
            } elseif (str_starts_with($line, 'data:')) {
                $data[] = ltrim(substr($line, 5));
            }
        };
        $this->options[CURLOPT_WRITEFUNCTION] = function ($curl, string $chunk) use (&$buffer, $dispatch): int {
            $this->streamBody .= $chunk;
            $buffer .= $chunk;
            while (($position = strpos($buffer, "\n")) !== false) {
                $dispatch(rtrim(substr($buffer, 0, $position), "\r"));
                $buffer = substr($buffer, $position + 1);
            }
            return strlen($chunk);
        };
        $this->streamFinish = static function () use (&$buffer, $dispatch): void {
            if ($buffer !== '') {
                $dispatch(rtrim($buffer, "\r"));
            }
            $dispatch('');
        };
        return $this;
    }

    /**
     * download 模式把响应体边下边写入指定文件。
     * @param string $path 本地文件路径
     * @return static
     */
    public function saveTo(string $path): static
    {
        $this->assertEnvelopeMode('download');
        $this->downloadPath = $path;
        return $this;
    }

    /**
     * 把请求体中的本地文件槽位绑定到本地文件，执行时从磁盘分段读取发送。
     * @param string $slot 信封声明的槽位名
     * @param string $path 本地文件路径
     * @return static
     */
    public function attach(string $slot, string $path): static
    {
        if (!array_key_exists($slot, $this->slots)) {
            throw new \LogicException('请求信封未声明本地文件槽位 ' . $slot);
        }
        $this->slots[$slot] = $path;
        return $this;
    }

    /** 本次请求的响应声明，交由 Response 解释。 */
    private array $responseDeclaration = [];

    /** binary、multipart 请求体，执行时组装为分段数据。 */
    private ?array $upload = null;

    /** multipart 分隔符。 */
    private string $boundary = '';

    /** @var array<string, ?string> 本地文件槽位 => 绑定的文件路径 */
    private array $slots = [];

    /** SSE 模式保留的响应体原文。 */
    protected ?string $streamBody = null;

    /** SSE 模式在传输结束后补发末尾事件。 */
    protected ?\Closure $streamFinish = null;

    /** download 模式的落盘路径。 */
    protected ?string $downloadPath = null;

    protected function assertEnvelopeMode(string $mode): void
    {
        if (($this->responseDeclaration['mode'] ?? null) !== $mode) {
            throw new \LogicException('请求信封 response.mode 为 ' . ($this->responseDeclaration['mode'] ?? '空') . '，不能按 ' . $mode . ' 接收');
        }
    }

    private function assertStreamFormat(string $format): void
    {
        $this->assertEnvelopeMode('stream');
        if ($this->responseDeclaration['format'] !== $format) {
            throw new \LogicException("当前接收方式要求 response.format 为 {$format}");
        }
    }

    private static function formBody(array $content): string
    {
        $pairs = [];
        foreach ($content as $name => $value) {
            foreach ((array)$value as $item) {
                $pairs[] = rawurlencode($name) . '=' . rawurlencode($item);
            }
        }
        return implode('&', $pairs);
    }

    /**
     * 组装上传分段：字符串原样发送，本地文件以打开的句柄分段读取。
     * @param list<resource> $files 打开的文件句柄，由调用方关闭
     * @return list<string|resource>
     */
    private function uploadSegments(array &$files): array
    {
        $content = function (array $source) use (&$files) {
            if ($source['type'] === 'base64') {
                return base64_decode($source['content'], true);
            }
            $path = $this->slots[$source['slot']];
            $file = fopen($path, 'rb');
            if ($file === false) {
                throw new \RuntimeException('上传文件无法读取：' . $path);
            }
            $files[] = $file;
            return $file;
        };
        if ($this->upload['type'] === 'binary') {
            return [$content($this->upload['source'])];
        }
        $quote = static fn(string $text): string => str_replace(['\\', '"'], ['\\\\', '\\"'], $text);
        $segments = [];
        foreach ($this->upload['parts'] as $part) {
            $head = '--' . $this->boundary . "\r\n" . 'Content-Disposition: form-data; name="' . $quote($part['name']) . '"';
            if (isset($part['source'])) {
                $segments[] = $head . '; filename="' . $quote($part['filename']) . "\"\r\nContent-Type: " . $part['mime'] . "\r\n\r\n";
                $segments[] = $content($part['source']);
                $segments[] = "\r\n";
            } else {
                $segments[] = $head . "\r\n\r\n" . $part['value'] . "\r\n";
            }
        }
        $segments[] = '--' . $this->boundary . "--\r\n";
        return $segments;
    }

    /** 按顺序读取上传分段，设置读取回调与请求体长度。 */
    private function prepareUpload(array $segments): void
    {
        $size = 0;
        foreach ($segments as $segment) {
            $size += is_string($segment) ? strlen($segment) : fstat($segment)['size'];
        }
        $index = 0;
        $offset = 0;
        $this->options[CURLOPT_UPLOAD] = 1;
        $this->options[CURLOPT_INFILESIZE] = $size;
        $this->options[CURLOPT_READFUNCTION] = static function ($curl, $stream, int $length) use ($segments, &$index, &$offset): string {
            while (isset($segments[$index])) {
                $segment = $segments[$index];
                $chunk = is_string($segment) ? (string)substr($segment, $offset, $length) : (string)fread($segment, $length);
                if ($chunk !== '') {
                    $offset += strlen($chunk);
                    return $chunk;
                }
                $index++;
                $offset = 0;
            }
            return '';
        };
    }

    public function execute(): Response
    {
        if ($this->upload === null) {
            return $this->send();
        }
        $unbound = array_keys(array_filter($this->slots, static fn(?string $path) => $path === null));
        if ($unbound !== []) {
            throw new \LogicException('请求信封的本地文件槽位未绑定：' . implode('、', $unbound) . '，须先调用 attach');
        }
        $files = [];
        try {
            $this->prepareUpload($this->uploadSegments($files));
            return $this->send();
        } finally {
            foreach ($files as $file) {
                fclose($file);
            }
        }
    }

    private function send(): Response
    {
        if (($this->responseDeclaration['mode'] ?? null) === 'discard') {
            $this->options[CURLOPT_WRITEFUNCTION] = static fn($curl, string $chunk): int => strlen($chunk);
        }
        if (($this->responseDeclaration['mode'] ?? null) === 'stream' && !isset($this->options[CURLOPT_WRITEFUNCTION])) {
            throw new \LogicException('请求信封为 stream 模式，须先调用 onChunk、onSse');
        }
        if (($this->responseDeclaration['mode'] ?? null) === 'download') {
            if ($this->downloadPath === null) {
                throw new \LogicException('请求信封为 download 模式，须先调用 saveTo');
            }
            $file = fopen($this->downloadPath, 'wb');
            if ($file === false) {
                throw new \RuntimeException('下载文件无法写入：' . $this->downloadPath);
            }
            $this->options[CURLOPT_FILE] = $file;
            unset($this->options[CURLOPT_RETURNTRANSFER]);
            try {
                curl_setopt_array($this->handler, $this->options);
                return new Response(curl_exec($this->handler), $this->handler, $this->options, $this->responseDeclaration);
            } finally {
                fclose($file);
            }
        }
        if ($this->streamFinish !== null) {
            curl_setopt_array($this->handler, $this->options);
            $raw = curl_exec($this->handler);
            ($this->streamFinish)();
            return new Response($raw === false ? false : $this->streamBody, $this->handler, $this->options, $this->responseDeclaration);
        }

        curl_setopt_array($this->handler, $this->options);
        if (curl_errno($this->handler)) {
            throw new \Exception(curl_error($this->handler), curl_errno($this->handler));
        }
        return new Response(curl_exec($this->handler),$this->handler,$this->options, $this->responseDeclaration);
    }


}
