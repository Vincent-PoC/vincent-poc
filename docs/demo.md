# Demo 准备（2026-12-22）

给演示者用的流程稿：每一段打开什么、点什么、说什么（英文那句可以直接照着讲），以及评审可能问的问题。
总长约 **17 分钟 + 问答**；配套的 slides 和架构说明页（中英文各一份）在 claude.ai 上，是私人页面，要给评审看时在页面上点分享。数字来自 production 当前的导入（import #10，2026-12-17 导入，读入 2,565 行），版本 `v1.8.1`；如果 demo 前重新导入过，先在 Overview 上核对一遍。

页面顶部的 **Data** 开关默认是 **Original data**：导出的每一行都算（和 ST 自己的报表一致），这时执照数 = 行数。切到 **Cleaned data**：完全重复的 18 行只算一次，执照按不同的执照号算。下面的数字先写 Original，括号里是 Cleaned。

出问题时的处理方法在 [runbook.md](runbook.md)。

## 前一天

- [ ] 用 **staging** 把整个流程完整走一遍，尤其是上传那一段（staging 的数据可能是旧的：先在 staging 的 Import 页上传一次完整 Excel，确认生效，就和 production 一样了）。
- [ ] 确认电脑里有这两个文件（都不在 git 里），而且**完整导出就是 production 现在用的那份**（2,565 行）。本机原来的 `EVCS_Full_Data_Export.xlsx` 是 11 月的 2,531 行旧版，用它生成的 demo 文件和 production 比，会多出一堆「消失的执照」：
  - `api/storage/app/private/imports/EVCS_Full_Data_Export.xlsx`：完整导出。从 production 的 **Data management → Import history** 里 import #10 那一行点 **File** 下载，换掉旧文件。
  - `api/storage/app/private/imports/demo-next-export.xlsx`：demo 用的「下一次导出」，删掉了 Perlis 的 2 行，3 个执照的容量各加 60 kW。换了完整导出后**重新生成一次**：`docker compose exec api php -d memory_limit=1G tests/Fixtures/make-demo-export.php`
- [ ] Ops 页：上一晚的 nightly 有跑，所有格子都是 ✓。没跑的话手动跑一次（runbook「The nightly did not run」）。
- [ ] Sentry 两个项目没有新的 issue。
- [ ] production 的 **Ask** 页问一次第 5b 段的问题，确认会回答、数字和 Overview / Charts 一致；Ops 页的 AI 卡片显示 enabled，当天剩余次数够用（production 每天 300 次模型请求，每题最多 3 次）。

## 当天，开始前 15–30 分钟

照 runbook 的「Before a demo」做，另外：

- [ ] 打开 `<production API>/health`，等到 200，API 就醒了。
- [ ] 浏览器开两个窗口：
  1. **公开页面**：https://evcs-dashboard-prod.pages.dev ，未登录，浅色模式，缩放 110%
  2. **admin**：同一个网址，已登录，先打开 Import 页
- [ ] 每个页面先点开一次，让浏览器缓存好代码。
- [ ] 关掉通知，在另一个分页打开 slides 和架构说明页，问答时用。

## 流程

### 1. 开场（1 分钟）

> "Suruhanjaya Tenaga publishes its EV charging licence register on a Looker Studio page: licences and AC/DC bays per state, the totals, and a list you can filter. It is good for looking things up, but not for understanding the market. I turned its export into a public dashboard that cleans the data, explains what it fixed, and answers what that page can't: who holds the market, how much of it is fast charging, and how the network grew."

说明范围：半岛 11 个州加吉隆坡、布城，共 13 个；Sabah 和 Sarawak 不在能源委员会的管辖范围，所以不在数据里，页面上也写明了（不是显示成 0）。

### 2. Overview（2.5 分钟）

打开 **Overview**。

- 关键数字（Original）：**2,545 个站点、2,545 张执照、6,177 台充电桩（AC 4,983 / DC 1,194）、DC 占 19.3%、装机 209.2 MW、312 个持牌人**。
- 切一下 **Cleaned data**：站点 2,527、执照 2,509、6,131 台、208.1 MW。
  > "Original matches the Energy Commission's own report row for row. Cleaned counts the 18 exact duplicate rows once and licences by distinct number. Nothing is deleted — the switch only changes how rows are counted."
  再切回 Original。
- **市场集中度**：前 5 大持牌人占全部台数的 **51.7%**，最大的 ChargeHere 一家 16.9%。
  > "Half of all charging units belong to five companies."
- **各州**：吉隆坡 2,001 台，比 Selangor 的 1,954 台还多，但 Selangor 的装机容量更大（61.1 MW 对 51.6 MW）：吉隆坡以 AC 慢充为主。
- **功率档**：最多的是 22 kW AC（3,015 台，51.3%）；180 kW 以上的超快充只有 **170 台（2.9%）**。另外有 302 台规格读不出，没有分档，图下有写。
  > "Fast charging is still rare: fewer than 3 % of units are above 180 kW."
- **趋势**：新执照在 2024 年 7 月达到高峰（一个月 106 个站点），之后每月仍有约 40–100 个。
- 顺手示范：**Table** 切换（同样的数字，给读屏软件和不看颜色的人），**放大**，**下载 PNG**（图片里有标题、来源和数据日期）。

### 3. Map（1.5 分钟）

打开 **Map**。

- 先看 **Units**：吉隆坡、Selangor、Penang 最深。
- 切到 **DC units**，再看排名或表格里的 DC 占比：东海岸反而高——Kelantan 71%、Terengganu 62%，吉隆坡只有 11.6%。
  > "In the cities most chargers are slow AC ones at offices and malls; outside them, licences are mostly DC fast chargers, likely along highways."
  - 要补一句：Kelantan 只有 21 台、Terengganu 34 台，数量少，比例看看就好。
- 滚轮放大到吉隆坡和布城，点 **Reset view**。
- 点 **Selangor** → 直接跳到 Explorer，已经按 Selangor 过滤。

### 4. Explorer（1.5 分钟）

- 网址里有 `?state=SELANGOR`：过滤条件可以直接分享。
- 按 **Units** 排序，搜索一个持牌人（例如 `ChargeHere`）。
- 指出行上的标记：黄色 ⚠ 是还在的问题，灰色 🔧 是导入时已修正的；展开一行看原始规格和它在 Excel 里的行号。
- **Download CSV**：导出的就是当前过滤后的行。

### 5. Charts（1.5 分钟）

- 选 **Licence holder · Top 5 · As: Share of total**：和 Overview 的集中度一样，但这里访客可以自己组合。
- 改成按 **Licence start month**，类型自动变成折线；选 **Cumulative line**：累计曲线一路上升到约 2,540 个站点（有效期读不出的 2 行不计入趋势）。
- 打开 **As** 下拉，指出灰掉的选项和原因（例如执照数不能相加，所以不能看占比）。
  > "The builder only offers charts that are honest for the data: no pie charts, no dual axes."
- 复制网址：别人打开就是同一张图。下载 PNG。

### 5b. Ask the data（1.5 分钟）

打开 **Ask**。

- 点示例 **Which state has the most DC chargers?**：几秒后回答 Selangor（production 上是 322 台 DC），下面有「AI generated」标签和它用到的数字表格。
- 接着在下面的输入框追问 **And in Johor?**：它会接着上一题回答（对话从上往下排，最新的在最下面）。
  > "The AI never sees the database. It can only call two read-only queries — the same ones behind the Charts page — and every number it quotes is listed underneath, so you can check it."
- 点表格旁的 **Open in Charts**：打开的就是同一张图。
- 再用马来文问一次，例如 **Berapa unit pengecas DC di Selangor?**：用马来文回答。
- 问一个数据外的问题（例如 "What is the weather in KL?"）：它会说只能回答这份数据。
- 可以提：免费的 Gemini 模型，staging 和 production 共用每天 500 次，所以 production 设了每天 300 次上限、每个 IP 每分钟 5 题；问题不保存。
- AI 偶尔会忙（回「busy」或「could not answer」）：直接说明这是免费额度的限制，再点一次，或跳过。

### 6. Data Quality（2 分钟）

- **Data Health Score 94.1**：没有未解决问题的原始行所占的比例。读入 2,565 行，去掉 18 行完全重复、admin 排除的 20 行，导入 2,527 行。
- 规则分成两个框：琥珀色的 **Still flagged**（程序不敢猜的，共 172 个）和绿色的 **Fixed during import**（共 248 个：名称合并 176、执照号格式 27、有效期格式 7、admin 更正 18、admin 排除 20）。
- 往上看 **Why the totals differ from the Energy Commission's own report**：18 行完全重复，就是 Original 和 Cleaned 差的那 18 个站点。
- 点 **kW mismatch**（17 行）：例如规格加起来 22 kW、容量栏写 220 kW。
  > "When the two disagree, installed MW always uses the capacity column, never the parsed spec — that rule is written down and tested."
- 每条清洗规则都是一个独立的类，有自己的单元测试。

### 7. Admin：导入一个新的导出（3 分钟）

切到 **admin 窗口**（已登录）。admin 页面接在主导航的公开页面后面（竖线后的 Data management、Ops、Audit log、Users），右上角的**头像菜单**里是账号信息和 Log out。

1. **Data management** 页 → 选 **Replace the live data**（这是完整的导出；默认的 Merge 会保留文件里没有的执照，Perlis 就不会消失）→ 上传 `demo-next-export.xlsx`。
2. 预览会显示：
   - 站点、执照、台数各少 2（Perlis 的 2 行，各 1 台 DC），装机约少 0.1 MW（Perlis 的 0.3 MW 减去，3 × 60 kW 加上）。确切数字在前一天彩排时记下来写在这里
   - production 的 18 个 admin 更正和 20 个排除会自动套用到新文件（这 3 行改了容量的除外，会列在「没有套用的修正」里，如果它们正好被更正过）
   - **警告：No charging units in the new file for: Perlis**
   - 执照变化：**2 个消失**（Perlis）、**3 个改变**（容量 +60 kW）
   > "A new export never goes live on its own. The admin sees what changed, and anything suspicious — a state disappearing, a big drop — is flagged before it can replace the data."
3. 点 **Discard**。公开窗口刷新：数字没变。
4. （可选）再上传一次完整 Excel：会被拒绝，"identical to the live import"。
5. （可选）在 **Update the live data** 点 **Start an update**：打开线上数据的一份副本，默认列出全部执照，可筛选或搜任何执照来更正、排除，或新增一个执照（充电桩填 kW、AC/DC 和台数），确认后才生效。示范完点 **Discard**。
   > "Corrections are kept with the reason, and applied again to the next official export as long as that licence has not changed."
6. 从导航打开 **Audit log**：刚才的登录、上传、丢弃都在，有时间和 IP。
7. 从导航打开 **Ops**：测试数量、后端覆盖率、每晚压测的 p95、安全扫描、staging 和 production 的健康状态，全部来自 CI。往下是：
   - **Run a load test**：可以选并发人数，从这里触发 GitHub Actions 的压测，结果回到这一页（一次约 16 分钟，demo 时只展示，不要按）。
   - **Ask the data (AI)**：是否开启、模型、今天用了几次。

> 不要在 demo 里点 **Import this file** 或 **Roll back**：会真的替换 production 的数据。真要示范，在 staging 上做。

### 8. 工程部分（1.5 分钟）

切回 slides 的架构几页（系统架构、导入数据流、Ask、CI/CD）。

- 两套环境：staging 跟着 `main` 自动部署；production 只能打 `v*` tag，经过 `release.yml` 的检查 → 部署 → 验证。现在是 `v1.8.1`（以 demo 前最后一次 release 为准，看 `docs/implementation.md` 的发布记录）。
- 每个 PR：Pest、Vitest、Playwright、k6 smoke、Trivy、Gitleaks、`composer audit` 全部通过才能 merge。
- 性能：production 上 k6 smoke p95 **285 ms**（v1.8.1 发布时）；本机 200 个并发用户 p95 **37 ms**（目标 < 500 ms）。
- 无障碍：axe 8 个页面浅色深色都是 0 个问题，Lighthouse 无障碍 100。
- 成本：全部用免费方案，Railway 每月约 1–2 美元，在 5 美元的免费额度内。Railway 不能用时，`infra/cloudrun/` 里有现成的 Cloud Run 迁移路径。
- 出问题怎么办：`docs/runbook.md`。

### 9. 收尾（30 秒）

> "Next steps would be population data per state for fairer comparisons."

## 评审可能问的问题

| 问题 | 回答要点 |
| --- | --- |
| 为什么没有 Sabah 和 Sarawak？ | 两州的电力供应不归能源委员会管，ST 的执照名单里没有。页面写明「不在数据内」，不显示为 0 |
| 209 MW 是怎么算的？ | 「KAPASITI PEPASANGAN(kW)」这一栏的总和 ÷ 1000（Original 209.18，Cleaned 208.14）。规格文字解析出来的 kW 只用来分功率档，不算 MW；两者对不上的 17 行标为 kW mismatch |
| 站点和执照为什么不一样？ | Original 下一样：每一行算一个站点、一张执照（2,545），和 ST 的报表一致。Cleaned 下，站点 = 去掉 18 行完全重复后的行（2,527），执照 = 不同的执照号（2,509）。有 36 行共用执照号（有些持牌人还不同，像是 ST 填错），都保留并标出来 |
| Health Score 怎么算？ | 原始行里没有未解决问题的比例。导入时已修正的问题不扣分 |
| ST 发了新的导出怎么办？ | admin 上传 → 预览和比对 → 有警告时要确认 → 生效；错了可以回滚到最近 5 次中的任何一次。每一步都记进 Audit log。第 7 段就是在示范这个 |
| admin 能不能直接改数据？ | 能，但都走同一个预览：在导入预览里更正、排除或新增一行（要写理由），或用「Update the live data」改线上数据，确认后才生效，每一步记进 Audit log。下一次上传官方导出时，原始值没变的行会自动重新套用这些更正；官方改了的行以官方为准，并列出没套用的 |
| 能承受多少流量？ | 本机 200 并发 p95 37 ms、300 并发突增也没有错误。每晚在 GitHub runner 上跑 80 / 120 并发（runner 只有 2 核，跑 200 会排队变慢但不出错），结果都在 Ops 页 |
| 安全怎么做？ | 公开接口只读、限流 120 次/分钟、CORS 只允许自己的前端；admin 用 Sanctum token（8 小时）、登录限 5 次/分钟；CI 用另一个只能写报告的 token；每个 PR 和每晚扫镜像（Trivy）、依赖（`composer audit`、Dependabot）、密钥（Gitleaks）；密钥只放在 Railway / GitHub / Cloudflare |
| 为什么选 Railway / Cloudflare / Supabase？ | 都不用绑信用卡，免费额度够用，staging 和 production 各一套也只要每月 1–2 美元。都是容器和静态文件，要换云就用 `infra/cloudrun/` |
| 为什么前端是纯静态，不用 SSR？ | 所有数据都来自公开 API，没有需要在服务器上渲染的内容；静态文件放在 Cloudflare 上，又快又免费，也不用多管一台服务器 |
| 第一次打开为什么慢？ | Railway 闲置会休眠，第一个请求要等它醒来；页面会显示「The server is waking up」。要常驻需要付费方案 |
| 为什么不用饼图？ | 人眼比较角度不准，切片一多就分不清；占比用一条分段长条，每段直接标百分比 |
| 测试覆盖多少？ | 后端覆盖率见 Ops 页（要求 ≥ 75%）；每条清洗规则都有单元测试；E2E 覆盖 proposal 的核心路径，包括 admin 上传 |
| AI 会不会乱编数字？ | 模型碰不到数据库，只能调两个只读查询（关键数字、Charts 的分组统计），参数照白名单检查；回答下面列出它用到的数字和对应的图。回答的文字是模型写的，所以标「AI generated」，提醒访客核对 |
| AI 要钱吗？问题会被存下来吗？ | 用 Gemini 免费额度（每天 500 次，staging 和 production 共用，各设上限）；用完显示「明天再试」，不会产生费用。问题不存数据库，只计数；但免费方案下 Google 可能用来改进模型，所以页面提醒不要输入个人资料。换供应商只改 Railway 变量 |
| 数据有多新？ | 页脚的「Data as of」是导入日期（2026-12-17），不是 ST 生成导出的日期。最新的执照开始于 2026 年 11 月 |

## 备用方案

| 情况 | 做法 |
| --- | --- |
| API 一直醒不来 | 等 30 秒再刷新；还是不行，看 runbook「The site shows an error」，同时改用 staging 演示（网址见 runbook） |
| production 和 staging 都不行 | 本机 `docker compose up -d --wait`，打开 http://localhost:3000（本机已有完整数据） |
| 网络不行 | 用本机的 docker compose；先确认本机已经导入完整数据 |
| 上传示范失败 | 跳过，改讲 Audit log 里之前的导入记录，以及 Import 页的导入历史 |
