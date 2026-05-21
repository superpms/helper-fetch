# API 参考

本文只列 `superpms/helper-fetch` 当前源码暴露的类、常量和公开方法。

## 包信息

- composer 包名：`superpms/helper-fetch`
- 命名空间：`pms\helper\fetch`
- 自动加载：`pms\\` -> `src/pms/`
- 运行要求：`php >= 8.1`、`ext-curl`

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

返回拆解出的 Cookie。只有请求开启 Header 返回时才可能有值，但当前 Header 开启路径存在 handler 类型覆盖风险，调用方不应把它视为稳定能力。

#### `getBody(): mixed`

返回响应体。默认情况下与原始响应相同。

#### `getJsonBody(bool $toArray = false): mixed`

body 是合法 JSON 时返回解码结果，否则返回 `null`。传 `true` 时返回数组。

#### `getXmlBody(bool $toArray = false): mixed`

尝试用 `simplexml_load_string()` 解析 body，再经 JSON 中转为对象或数组；失败返回 `null`。

#### `getHeaders(): array`

源码声明返回 `array`，但当前实现没有给 `$this->headers` 赋值，默认值是 `null`。

同时，开启 `CURLOPT_HEADER` 后构造函数会把 `formatRaw()` 返回的 Header 字符串写入 `$this->handler`，覆盖 typed `\CurlHandle` 属性。该路径属于需要维护者修复的实现边界，不是稳定 Header 数组读取能力。
