# Client 请求构建

`pms\helper\fetch\Client` 是本包唯一的请求构建与执行入口。它在构造函数中创建 cURL 句柄，在析构函数中关闭句柄，并通过链式方法维护一组 cURL 选项。

## 默认 cURL 选项

`Client::$options` 当前默认包含：

- `CURLOPT_RETURNTRANSFER => 1`：执行结果以字符串返回。
- `CURLOPT_HEADER => 0`：默认不把响应头放进返回值。
- `CURLOPT_FOLLOWLOCATION => 1`：跟随重定向。
- `CURLOPT_ENCODING => ''`：允许 cURL 自动处理 gzip 等编码。
- `CURLOPT_USERAGENT => UA_WIN_CHROME`：默认使用 Windows Chrome UA。
- `CURLOPT_AUTOREFERER => 1`：重定向时自动设置 Referer。
- `CURLOPT_CONNECTTIMEOUT => 120`
- `CURLOPT_TIMEOUT => 120`
- `CURLOPT_MAXREDIRS => 10`
- `CURLOPT_SSL_VERIFYPEER => 0`
- `CURLOPT_SSL_VERIFYHOST => 0`

默认关闭 SSL 证书校验是当前源码事实。安全敏感调用应通过 `addOptions()` 覆盖证书校验策略。

## User-Agent 常量

`Client` 内置以下 UA 常量，供调用方显式选择：

- `UA_WIN_CHROME`
- `UA_MAC_CHROME`
- `UA_ANDROID_CHROME`
- `UA_ANDROID_WECHAT`
- `UA_HARMONY_WECHAT`
- `UA_IOS_CHROME`
- `UA_IOS_WECHAT`

默认值是 `UA_WIN_CHROME`。需要切换时调用 `setUserAgent()`。

## URL 与方法

```php
$client->setUrl('https://example.com/api')
    ->setMethod('GET');
```

- `setUrl(string $uri)` 写入 `CURLOPT_URL`。
- `setMethod(string $method)` 会先转大写，再写入 `CURLOPT_CUSTOMREQUEST`。

调用 `setData()` 前应先调用 `setMethod()`。当前实现会读取 `CURLOPT_CUSTOMREQUEST` 并转大写，如果方法尚未设置，会触发未定义选项风险。

## 请求数据

### GET

`GET` 分支会把数据追加到 URL：

- 数组或对象：`http_build_query($data)`
- 非数组对象以外的值：按原值使用
- URL 无 `?` 时追加 `?`
- URL 已有 `?` 时追加 `&`

### POST

`POST` 分支会启用 `CURLOPT_POST` 并把原始 `$data` 写入 `CURLOPT_POSTFIELDS`。

直接使用 `setData()` 时由调用方编码数据并设置请求头。使用[请求信封](../reference/api.md#请求信封)时按 `request.body.type` 编码：binary、multipart 的文件内容按流读取发送，local 来源须先用 `attach($slot, $path)` 绑定本地文件。

### HEAD

`HEAD` 分支当前只设置 `CURLOPT_HEADER => 1`。这会让响应原始数据包含 Header，并触发 `Response` 的 Header 拆解路径。

## Header

```php
$client->addHeader('content-type', 'application/json;charset=utf-8');
$client->addHeader([
    'accept: application/json',
]);
```

`addHeader(array|string $header, mixed $value = null)` 支持两种形态：

- 传数组时，会把数组内容追加到已有 `CURLOPT_HTTPHEADER`。
- 传 key/value 时，会追加字符串 `"$header:$value"`。

调用方需要注意 cURL 接收的 Header 字符串格式。当前实现不会自动补空格，也不会校验 Header 名称。

## Cookie

`addCookie(array|string $cookie, mixed $value = null)` 会写入 `CURLOPT_COOKIE`。

当前实现适合非常谨慎地使用：数组分支会把数组合并到已有 Cookie 选项，key/value 分支内部变量名与 Header 分支不一致，维护时应先阅读源码再调整。需要稳定 Cookie 字符串时，更建议直接通过 `addOptions(CURLOPT_COOKIE, 'a=1; b=2')` 覆盖。

## 超时、Referer、User-Agent

- `setTimeout(int $timeout)`：写入 `CURLOPT_TIMEOUT`。
- `setReferer(string $referer)`：写入 `CURLOPT_REFERER`。
- `setUserAgent(string $userAgent)`：写入 `CURLOPT_USERAGENT`。

如果要调整连接超时、重定向次数、SSL 选项等未提供专门方法的 cURL 配置，使用 `addOptions()`。

## 执行

```php
$response = $client->execute();
```

`execute()` 会：

1. `curl_setopt_array($this->handler, $this->options)`
2. 检查 `curl_errno($this->handler)`
3. 执行 `curl_exec($this->handler)`
4. 返回 `new Response($raw, $this->handler, $this->options, $this->responseDeclaration)`

当前源码在 `curl_exec()` 前检查 `curl_errno()`。这意味着运行时传输错误是否被抛出，取决于 cURL 句柄在执行前已经携带的错误状态；维护错误处理时要特别核对这一点。
