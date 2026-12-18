# API 参考

本文只列 `superpms/helper-fetch` 当前源码暴露的类、常量和公开方法。

## 包信息

- composer 包名：`superpms/helper-fetch`
- 命名空间：`pms\helper\fetch`
- 自动加载：`pms\\` -> `src/pms/`
- 运行要求：`php >= 8.1`、`ext-curl`
- 公开类：`Client`、`Response`、`Envelope`、`EnvelopeTemplate`、`ParamRules`

## 请求信封

[`envelope.example.json`](envelope.example.json) 展示一次请求及其响应分支。格式见 APM：superpms 框架端 → 跨项目协议 →《请求信封格式》。

```php
use pms\helper\fetch\Client;
use pms\helper\fetch\Envelope;

$envelope = Envelope::fromJson($json);
$response = Client::fromEnvelope($envelope)->execute();
$result = $response->getResult();
$output = $response->getOutput();
```

- 顶层只有 `request`、`response`，两者都必填；request 只接受 `url`、`method`、`query`、`headers`、`body`、`timeout`、`connect_timeout`、`options`，出现其他键时抛出 `InvalidArgumentException`。
- `body.type` 为 json、form、text、binary、multipart。binary 写 `mime` 与 `source`；multipart 写有序的 `parts`，文本分段 `{name, value}`，文件分段 `{name, filename, mime, source}`。`source` 为 `{type: base64, content}` 或 `{type: local, slot}`。
- `response.mode` 必填：buffer（`format` 必填，json、xml 必须声明非空 `cases`）、stream（`format` 为 raw、sse）、download、discard（只报告传输结果）。
- `$envelope->request` 与 `$envelope->response` 是规范化的声明。`toArray()`、`toJson()` 导出信封，`fullUrl()` 返回追加查询参数后的地址，`slots()` 返回 local 来源的槽位名。`with(['request' => ['timeout' => 60]])` 返回新信封，按字段替换请求参数；传入 `response` 时整体替换响应声明。
- 执行前用 `Client::attach($slot, $path)` 绑定槽位，未绑定时 `execute()` 抛出异常。stream 的 raw、sse 分别绑定 `onChunk()`、`onSse()`，download 绑定 `saveTo($localPath)`。

### 响应分支

首次调用 `getResult()` 或 `getOutput()` 时，按顺序选择第一个匹配的 `response.cases` 项并缓存结果。每项提供 HTTP 状态码列表 `http_status` 和调用方自定的非空字符串 `result`，可附加 `schema` 与 `output`。HTTP 200 相同时可用 `{"type":"object","required":["code"],"properties":{"code":{"const":0}}}` 区分响应。

- `schema` 支持 JSON Schema 的单一 `type`、`required`、`properties`、布尔 `additionalProperties`、`items`、`const`、`enum`、`minLength`、`maxLength`、`minItems`、`maxItems`、`minimum`、`maximum`。未支持的关键字在构造时抛出 `InvalidArgumentException`。
- `output` 从解析后的响应体根部取值，例如 `{"code":"error.error_code","first":"items.0.id"}`。路径缺失时该字段为 `null`。`getOutput()` 把 JSON 对象转成关联数组，`getOutput(false)` 保留对象形态。
- 没有分支、未匹配、传输失败均返回 `null` 和 `[]`。需要解析的 JSON、XML 无效时分别抛出 `JsonException`、`UnexpectedValueException`，原文仍可通过 `getBody()` 读取。`withDeclaration($response)` 用另一份响应声明重新匹配同一次响应。

## 请求信封模板

[`envelope-template.example.json`](envelope-template.example.json) 展示一份带参数声明的模板。格式见 APM：superpms 框架端 → 跨项目协议 →《请求信封模板格式》。

```php
use pms\helper\fetch\EnvelopeTemplate;

$template = EnvelopeTemplate::fromJson($json);
$envelope = $template->bindParams(['sku' => 'A1', 'count' => 3]);
```

- `EnvelopeTemplate::fromArray()`、`fromJson()` 解析 `{params?, request, response}`；`toArray()` 导出。`$template->params` 为 `ParamRules`，嵌入模板为 null；`$template->references` 列出 `{ref, segments, position}`，position 为 url、text、json。
- `bindParams($values)` 按 params 校验并补默认值后绑定，返回 `Envelope`。`bind(callable $resolve)` 由嵌入方提供取值函数，入参为占位符路径段列表。
- `EnvelopeTemplate::checkReference(ParamRules $roots, array $reference, string $label)` 按参数根检查占位符位置；`EnvelopeTemplate::valueAt($value, $segments)` 按路径段取值。

## ParamRules

类名：`pms\helper\fetch\ParamRules`。字段规则「字段名 => 规则」，键为 desc、required、empty-text、default、type、enum、package、item、min、max、minlength、maxlength；type 为 string、int、float、boolean、array、enum、package、packages、data_url、http_url。

| 方法 | 作用 |
| --- | --- |
| `fromArray($rules, $path = 'params')` | 解析规则，错误信息含字段位置 |
| `toArray()` | 导出规范化规则 |
| `names()`、`has($name)`、`required($name)` | 字段名、是否声明、是否必填 |
| `apply($values, $path)` | 校验并规范化：严格类型、默认值、范围，丢弃未声明字段 |
| `applyPresent($values, $path)` | 只检查已提交字段 |
| `missing($values)` | 缺失且没有默认值的必填字段 |
| `locate($segments, $label)` | 沿路径查找规则，返回 `{type, required, open}` |
| `sameType($left, $leftName, $right, $rightName)` | 比较两个字段的类型声明 |
| `toJsonSchema()` | 转为 JSON Schema |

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
