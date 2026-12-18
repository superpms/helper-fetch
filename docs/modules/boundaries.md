# 模块边界

`helper-fetch` 的边界很窄：它只封装 cURL 请求执行和响应读取。判断一个需求是否应该放进本包时，先看它是否仍然是“通用 HTTP 传输能力”。

## 本包负责

- 创建和关闭 cURL 句柄。
- 维护默认 cURL 选项。
- 设置 URL、HTTP 方法、请求参数、Header、Cookie、超时、Referer、User-Agent。
- 执行请求并返回 `Response`。
- 提供原始响应、响应体、JSON/XML 解析和 cURL info 读取。
- 解析[请求信封](../reference/api.md#请求信封)，按声明匹配响应并提取输出。业务状态与后续操作由调用方决定。
- 解析[请求信封模板](../reference/api.md#请求信封模板)，按[字段规则](../reference/api.md#paramrules)校验参数并绑定占位符。占位符的根与取值来源由嵌入模板的协议决定。

## 本包不负责

- server 业务端路由、页面、按钮、运营流程。
- 平台或租户鉴权。
- 业务签名算法。
- 第三方接口的统一参数。
- 请求对象协议、callback、错误码翻译。
- 数据库、缓存、队列、日志、配置读取。
- 框架启动时的 Service、Hook、Facade 或自动挂载。

## 与 helper-hrb 的关系

当前 `superpms/helper-hrb` 会直接依赖本包：

- `HRBClient::execute()` 内部创建 `new Client()`。
- 上层 `HRBRequestInterface` 提供 method、uri、headers、arguments、query。
- `HRBClient` 合并默认 headers、arguments、query 后调用 `Client`。
- `HRBClient::after()` 默认把 `Response` 解析为 JSON。
- 最终结果交给 request callback。

因此，`helper-hrb` 是业务请求封装层，`helper-fetch` 是底层 HTTP 执行层。业务签名、统一 Header、Query 合并、callback 转换应留在 `helper-hrb` 或具体 kit。

## 与 server kit 的关系

server 当前多个 kit 的 `RequestClient` 通过 `helper-hrb` 间接接收 `pms\helper\fetch\Response`，例如腾讯、阿里云、微信支付、飞鹅云打印等接入代码会覆写 `before()` 或 `after()`：

- `before()` 常用于 JSON 编码、表单编码、签名、追加 Query 或 Header。
- `after()` 常用于 `getJsonBody()` 后把响应交给业务 callback。

这些 kit 的签名和协议不属于 `helper-fetch`。如果某个第三方接口请求失败，应先判断问题发生在：

1. kit 自身的签名、参数、Header 或编码。
2. `helper-hrb` 的请求对象合并和 callback。
3. `helper-fetch` 的 cURL 选项、数据拼接或响应读取。

不要因为远端业务报错就直接修改本包。

## 直接使用 Client 的场景

server 端当前也存在直接使用 `Client` 的代码，例如地址同步逻辑直接请求腾讯地图接口，并调用 `getJsonBody(true)` 读取数组。

适合直接使用 `Client` 的情况：

- 只是一次简单 HTTP 请求。
- 调用方自己能处理参数、Header、响应判断和错误语义。
- 不需要复用 HRB 请求对象、callback 或统一签名流程。

一旦出现稳定的第三方协议、统一签名、多个请求对象或可复用 callback，就应考虑放在上层包或 kit 中，而不是继续扩展 `helper-fetch`。
