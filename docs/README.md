# helper-fetch 文档入口

本目录是 `superpms/helper-fetch` 的包内开发文档。所有内容以当前包源码和 server 端现有使用方式为依据，面向需要维护或调用这个 composer 包的开发者。

## 先读

1. [getting-started/usage.md](getting-started/usage.md)：确认安装前提、最小调用方式和 server 端调用形态。
2. [core/client.md](core/client.md)：理解请求如何被构建并交给 cURL。
3. [core/response.md](core/response.md)：理解响应对象能读取什么，以及 Header/Cookie 的读取条件。
   可参考[请求信封示例](reference/envelope.example.json)、[请求信封模板示例](reference/envelope-template.example.json)和[响应分支](reference/api.md#响应分支)。

## 按问题读

- 想知道这个包能不能承担某个业务协议：读 [modules/boundaries.md](modules/boundaries.md)。
- 想改默认超时、UA、SSL、重定向或请求参数拼接：读 [core/client.md](core/client.md) 和 [internals/curl-lifecycle.md](internals/curl-lifecycle.md)。
- 想确认公开 API、方法签名和返回值：读 [reference/api.md](reference/api.md)。
- 想排查 `getJsonBody()`、`getXmlBody()` 或 Header/Cookie 的读取：读 [core/response.md](core/response.md)。

## 不在这里读

- HRB 请求对象、callback、业务签名和统一参数：属于 `superpms/helper-hrb` 或具体 kit，不属于本包。
- server 业务端页面、后台操作流程、运营动作：不属于 composer 包开发文档。
- 具体支付、地图、云服务的业务协议：本包只提供 HTTP 执行和响应读取，不解释上层业务协议。

## 目录结构

- `getting-started/`：安装、依赖、最小示例、当前 server 使用入口。
- `core/`：`Client` 和 `Response` 两个核心类的行为说明。
- `modules/`：包职责边界，以及与上层 helper、kit、server 业务代码的关系。
- `internals/`：cURL 生命周期、执行顺序和容易误判的实现细节。
- `reference/`：公开类、常量、方法和返回结构参考。
