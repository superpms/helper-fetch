<?php

namespace pms\helper\fetch;

class Response{

    protected array $headers = [];
    private int $status;
    private string $contentType;
    private ?array $matched = null;
    protected mixed $body = null;
    protected array|null $cookie = null;
    /** curl 执行错误码，0 表示传输完成 */
    protected int $errno = 0;
    /** curl 执行错误信息 */
    protected string $error = '';

    public function __construct(
        /**
         * @var mixed $raw 响应原始数据
         */
        protected mixed $raw,
        /**
         * @var \CurlHandle $handler 请求连接句柄
         */
        protected \CurlHandle $handler,
        /**
         * @var array 请求前置的选项
         */
        protected array $options,
        private array $declaration = [],
    ){

        $this->status = (int)curl_getinfo($handler, CURLINFO_HTTP_CODE);
        $this->contentType = strtolower(trim(explode(';', (string)curl_getinfo($handler, CURLINFO_CONTENT_TYPE), 2)[0]));
        $this->errno = curl_errno($this->handler);
        $this->error = curl_error($this->handler);
        if (isset($this->options[CURLOPT_HEADER]) && $this->options[CURLOPT_HEADER] && is_string($this->raw)) {
            list($header, $body, $cookie) = $this->formatRaw($this->raw);
            $this->headers = $header;
            $this->cookie = $cookie;
            $this->body = $body;
        } else {
            $this->body = $this->raw;
        }

    }

    /**
     * 获取CURL信息
     * @param int $opt CURLINFO_EFFECTIVE_URL - 最后一个有效的 301 URL地址
     *                 CURLINFO_HTTP_CODE - 最后一个收到的HTTP代码
     *                 CURLINFO_FILETIME - 远程获取文档的时间，如果无法获取，则返回值为“-1”
     *                 CURLINFO_TOTAL_TIME - 最后一次传输所消耗的时间
     *                 CURLINFO_NAMELOOKUP_TIME - 名称解析所消耗的时间
     *                 CURLINFO_CONNECT_TIME - 建立连接所消耗的时间
     *                 CURLINFO_PRETRANSFER_TIME - 从建立连接到准备传输所使用的时间
     *                 CURLINFO_STARTTRANSFER_TIME - 从建立连接到传输开始所使用的时间
     *                 CURLINFO_REDIRECT_TIME - 在事务传输开始前重定向所使用的时间
     *                 CURLINFO_SIZE_UPLOAD - 以字节为单位返回上传数据量的总值
     *                 CURLINFO_SIZE_DOWNLOAD - 以字节为单位返回下载数据量的总值
     *                 CURLINFO_SPEED_DOWNLOAD - 平均下载速度
     *                 CURLINFO_SPEED_UPLOAD - 平均上传速度
     *                 CURLINFO_HEADER_SIZE - header部分的大小
     *                 CURLINFO_HEADER_OUT - 发送请求的字符串
     *                 CURLINFO_REQUEST_SIZE - 在HTTP请求中有问题的请求的大小
     *                 CURLINFO_SSL_VERIFYRESULT - 通过设置CURLOPT_SSL_VERIFYPEER返回的SSL证书验证请求的结果
     *                 CURLINFO_CONTENT_LENGTH_DOWNLOAD - 从Content-Length: field中读取的下载内容长度
     *                 CURLINFO_CONTENT_LENGTH_UPLOAD - 上传内容大小的说明
     *                 CURLINFO_CONTENT_TYPE - 下载内容的Content-Type:值，NULL表示服务器没有发送有效的Content-Type: header
     * @return mixed
     */
    public function getInfo(int $opt): mixed{
        return curl_getinfo($this->handler, $opt);
    }

    /**
     * 获取 curl 执行错误码，0 表示传输完成（如 28 超时、56 接收失败、92 HTTP/2 流错误）
     * @return int
     */
    public function getErrno(): int
    {
        return $this->errno;
    }

    /**
     * 获取 curl 执行错误信息，传输完成时为空串
     * @return string
     */
    public function getError(): string
    {
        return $this->error;
    }

    public function getRaw()
    {
        return $this->raw;
    }


    public function getCookie()
    {
        return $this->cookie;
    }

    public function getBody()
    {
        return $this->body;
    }

    public function getJsonBody(bool $toArray = false): mixed
    {
        return is_string($this->body) ? json_decode($this->body, $toArray) : null;
    }

    public function getXmlBody(bool $toArray = false): mixed
    {
        if (!is_string($this->body)) {
            return null;
        }
        $xml = simplexml_load_string($this->body, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NOCDATA);
        return $xml === false ? null : json_decode(json_encode($xml, JSON_THROW_ON_ERROR), $toArray);
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * 按另一份 buffer 响应声明解释已收到的响应体，用于流式接收后按统一响应读取未进入事件的正文。
     * @param array $declaration 规范化的响应声明，取自 Envelope::$response
     * @return static
     */
    public function withDeclaration(array $declaration): static
    {
        $response = clone $this;
        $response->declaration = $declaration;
        $response->matched = null;
        return $response;
    }

    /** 首个匹配分支的调用方标识，未命中时返回 null。 */
    public function getResult(): ?string
    {
        return $this->matchCase()['result'];
    }

    /**
     * 按同一分支的 output 映射提取字段，未命中时返回空数组。
     * @param bool $assoc true 时 JSON 对象转为关联数组，false 时保留 stdClass，区分空对象与空列表
     */
    public function getOutput(bool $assoc = true): array
    {
        $output = $this->matchCase()['output'];
        return $assoc ? array_map(self::fieldValue(...), $output) : $output;
    }

    /** 按 HTTP 状态、媒体类型及响应结构匹配，保留原始响应供调用方检查。 */
    private function matchCase(): array
    {
        if ($this->matched !== null) {
            return $this->matched;
        }
        $empty = ['result' => null, 'output' => []];
        $cases = $this->declaration['cases'] ?? [];
        if (!$cases || $this->errno !== 0 || !is_string($this->body)
            || (isset($this->declaration['content_type']) && $this->declaration['content_type'] !== $this->contentType)) {
            return $this->matched = $empty;
        }

        $parsed = false;
        foreach ($cases as $case) {
            if (!in_array($this->status, $case['http_status'], true)) {
                continue;
            }
            if (!$parsed) {
                $body = match ($this->declaration['format']) {
                    'json' => json_decode($this->body, false, 512, JSON_THROW_ON_ERROR),
                    'xml' => $this->getXmlBody() ?? throw new \UnexpectedValueException('响应体不是有效的 XML'),
                    'raw', 'text' => $this->body,
                };
                $parsed = true;
            }
            if (!ResponseSchema::matches($case['schema'], $body)) {
                continue;
            }
            $output = [];
            foreach ($case['output'] as $name => $path) {
                $value = $body;
                foreach (explode('.', $path) as $segment) {
                    if ($value instanceof \stdClass) {
                        $value = $value->{$segment} ?? null;
                    } elseif (is_array($value)) {
                        $value = $value[$segment] ?? null;
                    } else {
                        $value = null;
                        break;
                    }
                }
                $output[$name] = $value;
            }
            return $this->matched = ['result' => $case['result'], 'output' => $output];
        }
        return $this->matched = $empty;
    }

    /** JSON 对象在字段提取后转换为 PHP 关联数组。 */
    private static function fieldValue(mixed $value): mixed
    {
        return is_array($value) || $value instanceof \stdClass
            ? array_map(self::fieldValue(...), (array)$value)
            : $value;
    }

    /** 仅从 cURL 记录的响应头范围取值，保留正文内的空行。 */
    protected function formatRaw(string $message): array
    {
        $length = (int)$this->getInfo(CURLINFO_HEADER_SIZE);
        $headers = substr($message, 0, $length);
        preg_match_all('/^Set-Cookie:\s*([^;\r\n]+)/mi', $headers, $matches);
        $blocks = explode("\r\n\r\n", rtrim($headers, "\r\n"));
        $fields = [];
        foreach (explode("\r\n", end($blocks)) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $fields[$name] = trim($value);
            }
        }
        return [$fields, substr($message, $length), $matches[1]];
    }
}
