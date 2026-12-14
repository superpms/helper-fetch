# API 参考

本文只列 `superpms/helper-fetch` 当前源码暴露的类、常量和公开方法。

## 包信息

- composer 包名：`superpms/helper-fetch`
- 命名空间：`pms\helper\fetch`
- 自动加载：`pms\\` -> `src/pms/`
- 运行要求：`php >= 8.1`、`ext-curl`

## 请求信封

[`envelope.example.json`](envelope.example.json) 展示一次请求及其响应分支。`Envelope::fromArray()` 和 `Envelope::fromJson()` 解析声明。`request` 必填 `url`、`method`、`timeout`，可配置 `query`、`headers`、`body`、`connect_timeout`、`options`。`response` 默认缓冲原文。

```php
use pms\helper\fetch\Client;
use pms\helper\fetch\Envelope;

$envelope = Envelope::fromJson($json);
$response = Client::fromEnvelope($envelope)->execute();
$result = $response->getResult();
$output = $response->getOutput();
```

- `$envelope->request` 与 `$envelope->response` 是规范化的声明。`toArray()` 和 `toJson()` 导出信封，`fullUrl()` 返回追加查询参数后的地址。`with(['request' => ['timeout' => 60]])` 返回新信封，按字段替换请求参数。传入 `response` 时整体替换响应声明。
- `response.mode` 默认为 `buffer`。`format` 支持 json、xml、text、raw。提供 `cases` 时默认 json，其他情况默认 raw。可用 `content_type` 指定媒体类型，匹配时忽略大小写和分号后的参数。
- `stream` 模式的 raw、sse 分别在执行前绑定 `onChunk()`、`onSse()`。`download` 模式绑定 `saveTo($localPath)`。这两种模式不匹配响应分支。

### 响应分支

首次调用 `getResult()` 或 `getOutput()` 时，按顺序选择第一个匹配的 `response.cases` 项并缓存结果。每项提供 HTTP 状态码列表 `http_status` 和调用方自定的非空字符串 `result`，可附加 `schema` 与 `output`。HTTP 200 相同时可用 `{"type":"object","required":["code"],"properties":{"code":{"const":0}}}` 区分响应。

- `schema` 支持 JSON Schema 的单一 `type`、`required`、`properties`、布尔 `additionalProperties`、`items`、`const`、`enum`、`minLength`、`maxLength`、`minItems`、`maxItems`、`minimum`、`maximum`。未支持的关键字在构造时抛出 `InvalidArgumentException`。
- `output` 从解析后的响应体根部取值。例如 `{"code":"error.error_code","first":"items.0.id"}`。路径缺失时该字段为 `null`，对象转成 PHP 关联数组。
- 没有分支、未匹配、传输失败均返回 `null` 和 `[]`。HTTP 错误状态可以显式声明分支。需要解析的 JSON、XML 无效时分别抛出 `JsonException`、`UnexpectedValueException`，原文仍可通过 `getBody()` 读取。业务含义由调用方决定。

## Client

类名：`pms\helper\fetch\Client`

### 常量

| 常量 | 用途 |
| --- | --- |
| `UA_WIN_CHROME` | Windows Chrome User-Agent，当前默认值 |
| `UA_MAC_CHROME` | macOS User-Agent |
| `UA_ANDROID_CHROME` | Android Chrome User-Agent |
| `UA_ANDROID_WECHAT` | Android WeChat User-Agent |
| `UA_HARMONY_WECHAT` | HarmonyOS WeChat User-Agent |
| `UA_IOS_CHROME` | iOS Safari/Chrome 风格 User-Agent |
| `UA_IOS_WECHAT` | iOS WeChat User-Agent |

### 方法

#### `__construct()`

创建 cURL 句柄。

#### `__destruct()`

关闭 cURL 句柄。

#### `addOptions(array|int $option, mixed $value = null): static`

写入 cURL 选项。单个选项推荐使用：

```php
$client->addOptions(CURLOPT_TIMEOUT, 10);
```

当前批量数组分支不是平铺合并语义，维护前应先阅读源码。

#### `setUrl(string $uri): static`

设置 `CURLOPT_URL`。

#### `setMethod(string $method): static`

把方法名转为大写后写入 `CURLOPT_CUSTOMREQUEST`。

#### `setData(mixed $data): static`

根据当前请求方法处理请求数据：

- `GET`：把数据拼到 URL 查询串。
- `POST`：设置 `CURLOPT_POST` 和 `CURLOPT_POSTFIELDS`。
- `HEAD`：设置 `CURLOPT_HEADER`。

调用前应先 `setMethod()`。

#### `addHeader(array|string $header, mixed $value = null): static`

追加 `CURLOPT_HTTPHEADER`。

```php
$client->addHeader('content-type', 'application/json');
$client->addHeader(['accept: application/json']);
```

#### `addCookie(array|string $cookie, mixed $value = null): static`

写入 `CURLOPT_COOKIE`。复杂 Cookie 建议直接通过 `addOptions(CURLOPT_COOKIE, $cookieString)` 明确覆盖。

#### `setTimeout(int $timeout): static`

设置 `CURLOPT_TIMEOUT`。

#### `setReferer(string $referer): static`

设置 `CURLOPT_REFERER`。

#### `setUserAgent(string $userAgent): static`

设置 `CURLOPT_USERAGENT`。

#### `execute(): Response`

应用选项、执行 cURL 请求并返回 `Response`。

可能抛出 `\Exception`。当前异常检查发生在 `curl_exec()` 前，增强错误处理时需要同步调整实现和文档。

## Response

类名：`pms\helper\fetch\Response`

### 构造函数

```php
public function __construct(
    mixed $raw,
    \CurlHandle $handler,
    array $options,
    array $declaration = [],
)
```

通常由 `Client::execute()` 创建，调用方不需要直接 new。

### 方法

#### `getInfo(int $opt): mixed`

返回 `curl_getinfo($this->handler, $opt)`。

常用参数包括：

- `CURLINFO_HTTP_CODE`
- `CURLINFO_EFFECTIVE_URL`
- `CURLINFO_TOTAL_TIME`
- `CURLINFO_CONTENT_TYPE`

#### `getRaw(): mixed`

返回 `curl_exec()` 原始结果。

#### `getCookie(): mixed`

启用响应头拆解时返回 Set-Cookie 名值列表，默认返回 `null`。

#### `getBody(): mixed`

返回响应体。默认情况下与原始响应相同。

#### `getJsonBody(bool $toArray = false): mixed`

body 是合法 JSON 时返回解码结果，否则返回 `null`。传 `true` 时返回数组。

#### `getXmlBody(bool $toArray = false): mixed`

尝试用 `simplexml_load_string()` 解析 body，再经 JSON 中转为对象或数组；失败返回 `null`。

#### `getHeaders(): array`

启用 `CURLOPT_HEADER` 后返回最终响应头的键值映射，默认返回空数组。

#### `getResult(): ?string` 和 `getOutput(): array`

返回命中分支的自定义标识和映射字段，详见[响应分支](#响应分支)。

#### `getErrno(): int` 和 `getError(): string`

读取本次执行的 cURL 错误码和错误信息。传输完成时错误码为 0。
