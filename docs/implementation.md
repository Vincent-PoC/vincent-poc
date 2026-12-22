# EVCS Dashboard 实施记录

最后更新：2026-12-10

[proposal.md](proposal.md) 是 2026-12-08 定下的原始方案（v4），保持原样不改。本文件记录实际做了什么，以及开发中和原方案不同的决定。两份文件不一致时，以本文件为准。

## 进度

对照 proposal 的排期：

| 排期 | 内容 | 状态 |
| --- | --- | --- |
| 12-08 | Profiling + 骨架 | 完成 |
| 12-09 | CI + Staging 上线 | 完成：API 在 Railway，前端在 Cloudflare Pages，数据库在 Supabase |
| 12-10 – 12-11 | 导入 + 清洗规则 + API | 已提前完成：导入与 8 条清洗规则、统计 API、Explorer API、Data Quality API、Admin 登录与上传 API |
| 12-14 – 12-16 | 前端页面 + E2E | 完成：Overview、Explorer、州级地图、Data Quality、Admin 五个页面，E2E 覆盖 proposal 的核心路径 |
| 12-17 | 压测 + 安全扫描 + 监控 | 完成：k6 smoke / load / spike、Trivy、Gitleaks、Dependabot、`composer audit` 已在 CI 中运行（load / spike 和扫描每晚跑），结果送到 admin 的 CloudOps 页 `/admin/ops`；Sentry（API + 前端）已接入，UptimeRobot 每 30 分钟检查 `/health` |
| 12-18 | 功能冻结 + 发布 production | 已提前完成：2026-12-11 发布 `v1.0.1` 到 production，并导入完整数据；之后 `v1.1.0`、`v1.2.0`。冻结前已完成并于 2026-12-14 发布为 `v1.3.0`：导入预览与回滚、audit logs、Charts 图表类型与图片下载、无障碍修正、「服务器正在唤醒」提示；DoD 文档：README 架构图、`docs/runbook.md`、Cloud Run 迁移（`infra/cloudrun/` 的 Terraform 和手动部署 workflow） |

## 和 proposal 不同的决定

| 项目 | proposal 原文 | 实际做法 | 原因 | 日期 |
| --- | --- | --- | --- | --- |
| 原始 Excel 的保存 | 上传的原始 Excel 存到 Supabase Storage，方便追溯 | 不保存。导入完成后文件即丢弃 | 每次导入的批次、每条规则的行数和每条问题记录都已存进数据库，足以追溯；省掉 S3 依赖和 Storage 密钥 | 2026-12-09 |
| GitHub repo | 设为 public；`main` 开 branch protection；报告发布到 GitHub Pages；扫描结果以 SARIF 进 GitHub Security | repo 在 `Vincent-PoC` 组织下，暂时 private，必要时再公开。公开前：不直接 push `main`，PR 且 CI 全绿后由本人合并；报告先发布到 Cloudflare Pages 上的报告站，2026-12-11 起改为 admin 才能看的 CloudOps 页（见下两行）；扫描结果留在 CI 日志。公开后再开 branch protection（规则已存于 `.github/branch-protection.json`）和 SARIF | 免费组织的 private repo 不能用 branch protection；private 每月 2,000 分钟 Actions 额度，workflow 保持精简 | 2026-12-09 |
| 测试报告中心（2026-12-11 起由「CloudOps 看板」取代） | 发布到 GitHub Pages | 发布到单独的 Cloudflare Pages 项目 `evcs-dashboard-reports`（https://evcs-dashboard-reports.pages.dev），看板页脚有链接。`publish-reports.yml` 在每次合并到 `main` 和每晚 nightly 之后运行：取被合并 PR 的 `pr.yml` 结果和最新一次 nightly 的结果，用 `scripts/build-report-site.mjs` 生成一页汇总（Pest / Vitest / Playwright 测试数、后端覆盖率、k6 各项 p95 和错误率、Trivy / composer audit / Gitleaks / staging `/health` 结果），并附完整的 Playwright 报告和扫描原文。覆盖率 HTML 不发布 | 免费组织的 private repo 不能用 GitHub Pages；放在 Cloudflare 上，不用等 repo 公开。覆盖率 HTML 含 API 源代码，repo 还是 private | 2026-12-10 |
| Sentry | Sentry（Laravel + Nuxt），实时捕获前后端异常 | API 用 `sentry/sentry-laravel`（`Integration::handles`）；前端用 `@sentry/vue`，在 client plugin 里按 `NUXT_PUBLIC_SENTRY_DSN` 动态加载，不用 `@sentry/nuxt` 模块。只报未处理的错误：不开 tracing、profiling，不发个人数据。没有 DSN（本地、CI）时完全关闭。环境名为 `staging` | 前端是纯静态 SPA，`@sentry/nuxt` 的服务端部分和构建插件都用不上；tracing 会增加每个请求的开销，影响压测结果，proposal 也只要求异常告警 | 2026-12-10 |
| UptimeRobot 间隔 | 未指定 | 每 30 分钟检查一次 `/health`，失败时发邮件 | 更短的间隔会让 Railway 一直不休眠，多用额度；30 分钟足以发现宕机 | 2026-12-10 |
| production 发布 | `release.yml`：打 `v*` tag → 人工批准（GitHub Environment）→ 部署 production | production 是另一套 Railway 服务和 Supabase 项目，API 从 `release` 分支部署；前端由 `release.yml` 构建，用 Wrangler 上传到 Cloudflare Pages 项目 `evcs-dashboard-prod`（2026-12-10 修订：Cloudflare 一个 repo 只能连一个 Git 集成的 Pages 项目，已被 staging 占用）。`release.yml` 检查 tag 在 `main` 上、对应 PR 的 CI 通过 → environment `production` → 把 `release` 分支移到这个 tag → 等 production `/api/ping` 返回该 commit（`RAILWAY_GIT_COMMIT_SHA`），再查 `/health`、前端，跑 k6 smoke。回滚：手动运行 `release.yml`，填旧的 tag。repo 公开前，「人工批准」就是由本人打 tag；公开后给 environment 加 required reviewer | 免费组织的 private repo 不能给 environment 设 required reviewer。从分支部署沿用 Railway 和 Cloudflare 的 GitHub 集成，不需要部署 token。实测 API 空闲时约 58 MB 内存，两个服务每月约 1–2 美元，在 Railway 免费版每月 5 美元额度内 | 2026-12-10 |
| Admin 入口 | 未指定 | 顶部右侧、深色模式按钮旁边的 **Log in** 按钮；登录后变为 **Log out**，导航栏多出 **Import**（原 Admin 页）。页脚不再放 Admin 和测试报告链接。Header 左侧加原创 logo（充电插头加闪电），同时用作网站图标 | 用户反馈：入口要明显，登录状态要看得出来 | 2026-12-11 |
| 地图配色与缩放 | 州级色块地图 | 每个指标各用一种颜色的单色渐变：台数紫、AC 蓝、DC 橙（与 Overview 的 AC / DC 一致）、装机容量绿、站点数青；排名条用同一颜色。每组颜色都通过 dataviz 校验器的单一色相、亮度单调和级差检查（浅色、深色各一组）；最浅一级接近背景是有意的（连续量，不是分级）。地图可以滚轮 / 双指缩放、拖动，「Reset view」复原 | 用户反馈：切换指标时颜色要能区分；吉隆坡、布城放大后更容易点 | 2026-12-11 |
| 分类色对色盲更友好 | 未提出 | 图表分类色第 3–5 格由青绿、黄、粉改为青绿（调过）、深红、紫；第 1–2 格（AC 蓝、DC 橙）不变。以前只检查相邻两色；但看 legend 对照市场集中度条（Overview、Charts 页的组成条）时，任何两色都可能要分，所以改用 dataviz 校验器的 `--pairs all`（所有两两组合）。旧配色在这项检查下：浅色模式粉与青绿在绿色弱下只差 ΔE 4.4，深色模式有一对只差 0.4，黄与橙一般视力也偏近（12.4）。新配色：红、绿色弱最差 ΔE 浅色 12.2 / 深色 11.5（目标 ≥ 8），一般视力最差 20.0 / 19.6（≥ 15），浅色、深色每格同一色相；用校验器的算法在 OKLCH 空间搜索得出，排除偏褐、偏橄榄色。对比度：浅色模式青绿、深色模式深红和紫在背景上低于 3:1，照旧靠图例、表格视图和数值标签（调亮会让分色检查不过）。同日用户要求组成条更好看：条变细（28 px）、段间 2 px 间隔、百分比加粗、「Other」改浅灰（浅色 `#c4c4c4`、深色 `#3d4452`）让具名的颜色突出；Overview 的条上方加括号「Top 5 licence holders: 51.8%」 | 用户 2026-12-16 要求颜色对色盲更友好，不加编号或花纹；之后要求组成条更好看 | 2026-12-16 |
| 卡片放大与表格滚动 | 未指定 | 每张图表卡片右上角：图表 / 表格切换，旁边是放大按钮；放大后在近全屏的弹窗里显示同一张图或表格（工具栏如地图的指标切换也在里面），Esc 或关闭按钮回到原处。Explorer 和问题记录的表格限高 70vh，在表格内滚动，表头固定 | 弹窗不改变页面布局，关闭后仍在原位置；手机上也看得清。用户原本考虑把放大的卡片移到最上面，讨论后选了弹窗 | 2026-12-11 |
| 市场集中度图 | 未指定 | Overview 加一张「How concentrated is the market?」：一条横向分段长条，前 5 大持牌人 + 「Other」，各占全部充电桩台数的比例（目前前 5 大合计 51.8%）。前 5 段用分类色槽 1–5（固定顺序），Other 用灰色；10% 以上的段在下方标百分比，图例列出每一段的名称和百分比，另有表格视图。数据来自现有 `/api/stats/operators`，API 不变 | 用户要饼图。按 dataviz 规则，部分占整体用分段长条比饼图准确（长度比角度好比较），所以讨论后选了分段长条；先只做持牌人 | 2026-12-11 |
| CloudOps 看板（测试与安全只给 admin 看） | 测试报告中心**可公开访问**（Definition of Done） | 测试、性能、安全扫描和健康检查的结果改放在看板里的 admin 页 `/admin/ops`，要登录才看得到；公开的报告站 `evcs-dashboard-reports` 停用。CI 在每次合并到 `main` 和每晚 nightly 之后，把摘要（测试数、覆盖率、k6 p95 / 错误率、Trivy / composer audit / Gitleaks、staging / production `/health`）`POST` 到 `/api/ops/reports`，用专用的 `OPS_INGEST_TOKEN` bearer token（GitHub secret，同值设在 Railway staging 和 production），不用 admin 账号；没设 token 时这个接口关闭（503）。存在 `ops_reports` 表，同一次 run 重送会覆盖，保留 90 天；admin 用 `GET /api/admin/ops` 读最新一次 main、最新一次 nightly 和最近 30 晚的 k6 趋势。完整的 Playwright 报告只留在 GitHub Actions artifact。`ops-report.yml`（取代 `publish-reports.yml`）用 `scripts/ops-summary.mjs` 生成摘要，送到 staging 和 production 两边；nightly 另外检查 production `/health`，也让 production 的 Supabase 不会因 7 天没活动而暂停。页面 `/admin/ops`：5 个状态格（测试、覆盖率、load p95、安全扫描、健康），每晚 k6 p95 趋势图（附 500 ms 目标线），测试 / k6 / 扫描与健康三张表；状态都用图标加文字 | 用户要一个只有 CloudOps 能看的安全 / 运维状态看板：扫描结果、commit 和压测数字属于内部信息，不该公开。偏离 proposal 的「可公开访问」，经用户确认 | 2026-12-11 |
| 在 Ops 页调压测人数 | 未提出（proposal：k6 load 200 VU） | Ops 页「Run a load test」卡片：填 load 和 spike 的 VU（10–200），API 用 GitHub API 触发 `nightly.yml`（`workflow_dispatch` 新增 `load_vus`、`spike_vus`、`requested_by` 三个输入），跑完整个 nightly（压测、扫描、health，约 16 分钟），结果照常进 Ops 页；这样触发的不发日报邮件。同一时间只能有一个 nightly 在跑（409），每 10 分钟最多 3 次，记进 Audit log（`ops.load_test_started`）。发给 GitHub 的只有 `admin #id`，不含姓名和 email。需要 Railway 变量 `GITHUB_ACTIONS_TOKEN`（fine-grained，只给这个 repo 的 Actions 读写）；没设就显示怎么设定，按钮不出现。私有 repo 的 runner 约 143 req/s 上限，卡片上注明 120 VU 以上可能达不到 p95 目标 | 用户要求；不用改 `nightly.yml` 就能试不同人数，且不另建压测流程 | 2026-12-15 |
| 用 AI 问数据 | 未提出（bonus 之外，原列在 Future work） | 公开的 Ask 页（`POST /api/ask`，`GET /api/ask` 看是否开启和今日剩余次数）。模型不碰数据库，只能调两个只读工具：`get_overview`（关键数字）和 `get_breakdown`（Charts 用的 `App\Stats\Breakdown`，参数照 `/api/stats/breakdown` 的白名单检查，州名只能是当前数据里有的州），不合法的参数作为错误退回给模型。每题最多 3 次模型请求，最后一次不许再调工具。回答标「AI generated」，下面列出用到的数字表格和「Open in Charts」链接；回答只当纯文字显示。经 Laravel Http 调 OpenAI 兼容的 chat completions，默认 Gemini（`AI_BASE_URL`、`AI_MODEL`，默认 `gemini-3.5-flash-lite`），换供应商只改环境变量，不加套件 | 用户要求（2026-12-15）：公开给所有访客，用免费模型；数字只来自 dashboard 自己的 SQL，答错时访客能核对 | 2026-12-15 |
| AI 的用量上限与隐私 | — | 所有访客合计每天最多 `AI_DAILY_LIMIT` 次模型请求（默认 200，按马来西亚时间算日，计数在 cache，重新部署会归零，供应商自己的免费额度是最后一道防线）；每个 IP 每分钟 5 题；同一题（忽略大小写和空格）在同一份导入下从 cache 回答，不再计次。用完、供应商限流时回 429，没设 key 或出错时回 503，都附友善说明。问题不存进数据库也不写 Audit log（Future work 原本写要记 Audit log：Audit log 记的是 admin 操作，访客的问题可能含个人信息，所以只计数不保存）；页面提示问题会送到 AI 供应商。Gemini 免费层的数据会被 Google 用于改进产品，所以页面请访客不要输入个人信息 | 免费额度有限，公开页面不能让一个人用光；隐私上少存为好 | 2026-12-15 |
| AI 的 API key 不在 Ops 页修改 | — | `AI_API_KEY` 只放在 Railway 变量（staging 和 production 各一），不做成在 Ops 页修改。Ops 页的「Ask the data (AI)」卡片只显示是否开启、模型、今日已用和剩余次数 | key 放进数据库就要另做加密存储、审计和防泄露，代码变多且在冻结前；能在网页上改，后台账号一旦被盗，key 就跟着泄露（现在被盗只能看，拿不到 key）；换 key 很少发生，在 Railway 改变量后服务自动重启，几分钟就好；其他密钥（`OPS_INGEST_TOKEN`、`GITHUB_ACTIONS_TOKEN`、`MAIL_PASSWORD`）也都这样管理，保持一致 | 2026-12-15 |
| AI 每日上限的设定 | — | AI Studio 显示 Gemini 3.5 Flash Lite 免费层为 15 RPM、250K TPM、**500 RPD**，以 Google 项目计（项目 EVCS）。staging 和 production 用同一个项目，额度共用，所以 Railway 设 `AI_DAILY_LIMIT` production = 300、staging = 100，合计 400，留出余量：Google 按太平洋时间午夜重置，我们按马来西亚时间计数；重新部署会把我们的计数归零。15 RPM 在多人同时提问时可能碰到，页面会显示「busy」 | 用户在 AI Studio 查得额度（2026-12-16） | 2026-12-16 |
| smoke 预热 | k6 smoke p95 < 500 ms | `tests/k6/smoke.js` 先在 `setup()` 里发 10 次 `/api/ping` 预热（不计时，单次最长等 60 s），门槛只算标为 `phase:measure` 的请求（p95 < 500 ms、错误 < 1%），门槛本身不变。`ops-summary.mjs` 报告的也是计时阶段的 p95 | 刚部署或刚从休眠唤醒的 Railway 服务前几个请求很慢，加上 GitHub runner 在美国、API 在新加坡，smoke 偶尔超过 500 ms 而误报失败（staging 547 ms、v1.1.0 发布时 production 571 ms，都是 0 错误，重跑即过）。预热后本机 p95 226 ms、staging 181 ms | 2026-12-11 |
| Audit logs | 加分项 | admin 专用页 `/admin/audit`（导航「Audit log」）：记录登录成功、登录失败（记下尝试的邮箱，不记密码）、登出、上传待确认、上传被拒（原因）、确认、丢弃、回滚、命令行导入。每条记录时间、动作、账号、对象（如 `import #12`）、细节（文件名、行数、Health Score、警告数）、IP 和浏览器。只能新增：model 拒绝修改和删除；保留 1 年，写入新记录时删除更早的。可按动作筛选（网址 `?action=`），每页 50 条。`GET /api/admin/audit-logs` | 用户 2026-12-13 明确要求做这个加分项；和导入预览、回滚一起做，以后 admin 编辑数据也记在这里 | 2026-12-13 |
| 导入前修正问题行 | 未提出（proposal：清洗规则自动处理，数据以 ST 导出为准） | 待确认的导入在预览里列出「Rows with issues」：默认是还有未修复问题的行（exact duplicate 已被排除，不列），可按问题类型筛选，也能看已修正和已排除的行。每行可 **Correct**：改执照号、持牌人、州、区、地址、规格文字、AC/DC 台数、装机容量、有效期这些源值；保存后这一行重跑清洗规则（exact duplicate 规则除外，它要和整张表比较），再重跑需要整批数据的规则（duplicate licence、持牌人名称合并），重算问题数、Health Score 和比对。也可 **Leave out**（要写原因）：这一行不导入。只有待确认的导入能改，确认后修正就进入公开数据。新增两个问题代码，都算「已修复」：`manual_fix`（记下每个栏位的原值和新值，改两次保留第一次的原值）和 `row_excluded`（记下原因和这一行的执照号、持牌人、州、台数）；Data Quality 页和 Explorer 会显示「Corrected by admin」「Left out by admin」。每次修正和排除都记进 Audit log（`import.row_edited`、`import.row_excluded`，含改前改后）。修正和排除会带到下一次导入（2026-12-15 用户要求，原来只对当次导入有效）：上传新文件时，拿当前公开导入里每条 `manual_fix` / `row_excluded` 记下的行指纹（改之前整行源值的 sha1，不含行号，改两次保留第一次的），在新文件里找源值完全一样的行，再做一次同样的修正或排除（重跑规则、记 `manual_fix` / `row_excluded`，上下文带 `carried_from`），所以修正会一直跟着没变的行走下去。ST 改过这一行（源值变了）就以官方为准，不套用。结果存在 `imports.carried_fixes`（`from_import`、`applied`、`not_applied`），上传和 `GET /api/admin/imports/{id}` 都会返回；预览顶部显示「N earlier fixes were applied again」和「The Energy Commission changed these rows」两个提示。之前没有指纹的旧修正按原值还原出改前的行再比对（`App\Import\CarriedFixes`）。没有另建表：修正本来就记在 `import_issues` 里。`GET /api/admin/imports/{id}/rows`、`PATCH /api/admin/imports/{id}/rows/{row}`、`POST /api/admin/imports/{id}/rows/{row}/exclude` | 用户 2026-12-14 要求「上传时检查问题，让 admin 在合并前修正」；选「可改栏位 + 可排除整行」和「只对这次有效」，自动套用到以后的导入写进 Future work。这改变了 proposal「问题只由规则处理」的做法，所以问题代码清单（CLAUDE.md 数据规则）加上两个手动代码 | 2026-12-14 |
| Admin 修改已上线的数据 | 未提出（数据以 ST 导出为准） | 用户 2026-12-11 提出、2026-12-15 要求做。Import 页「Update the live data」（按钮 **Start an update**；2026-12-16 用户觉得 Edit / Change 不好，统一改叫 Update）用 SQL 把当前公开导入的行和问题记录（含修正、排除、新增）复制成一份待确认的导入（`imports.edit_of` 指向原导入；不读原文件，所以没保存文件的旧导入也能编辑，完整数据约 5 秒），在同一个预览里：按执照号或持牌人搜索任何一行（`?q=`）来修正或排除；**Add a row** 新增一行 ST 导出里没有的数据（10 个源值都要填，加原因），一样跑清洗规则，问题代码 `row_added`（算已修复，在 Health Score 里算一行源数据；Explorer、Data Quality 显示「Added by admin」）。排除一行新增的行就是把它删掉。确认后上线，可回滚。下次上传：修正和排除照 D2 的指纹规则套用；新增的行按当前的值再加回去，但新导出里出现了这个执照号（而原来的导出没有）就以官方为准，列在「not applied」里。审计：`import.edit_started`、`import.row_added`。没有另建「手动调整」表：修正本来就记在 `import_issues`，复制和带到下次导入都沿用 D2 的做法。 | 用户要求；重用已有的预览、比对、确认、回滚和审计 | 2026-12-15 |
| 多个 admin 账号 | CLAUDE.md 简化项：只有一个 admin 账号 | `ADMIN_EMAIL` 那个账号是主 admin（`role` = `owner`，由 seeder 设定，migration 也把现有账号设为 owner）。主 admin 在 **Users** 页新增其他 admin（名字、邮箱、初始密码至少 12 字符，由主 admin 自己交给对方）、改名、设新密码、停用或启用。其他 admin（`role` = `admin`）可以上传、修正、确认、丢弃、回滚导入，看 Audit log；**看不到 Ops，也不能管理账号**：API 用 `owner` middleware 返回 403，导航不显示 Ops 和 Users，直接输入网址会被带回 Import 页。停用的账号登录时和密码错误一样的提示（Audit log 记原因），已有的 token 全部删除，另有一道检查挡住停用账号的 token；设新密码也会删除 token。主 admin 自己的账号只用 `ADMIN_EMAIL` / `ADMIN_PASSWORD` 管理，API 不能停用或修改它。每个动作都记进 Audit log（`user.created`、`user.updated`、`user.password_reset`、`user.disabled`、`user.enabled`）。`GET|POST /api/admin/users`、`PATCH /api/admin/users/{id}` | 用户 2026-12-14 要求「加其他 admin，除了 Ops 都可以用」，选「主 admin 管理」。这改变了 CLAUDE.md 简化项「一个 admin 账号」，已同步更新 CLAUDE.md | 2026-12-14 |
| admin 可用页面由主 admin 分配 | 上一条：其他 admin 固定没有 Ops | 每个 admin 账号有 `permissions`：Import（上传、修正、确认、丢弃、回滚）、Audit log、Ops 三个页面中的任意几个；新账号默认 Import + Audit log。主 admin 总是有全部页面，Users 页（管理账号）只有主 admin 能用，不能分配。API 用 `page:imports|audit|ops` middleware 检查，返回 403；导航只显示可用的页面；直接输入网址会被带回 `/admin`，没有 Import 的账号在那里看到可打开的页面列表。改页面要在对话框里输入 `CONFIRM` 才能保存（前端按钮在输入前停用，API 也要求 `confirm: "CONFIRM"`，否则 422），对话框显示改前 → 改后。每次改动记进 Audit log（`user.permissions_changed`，含改前改后）。改动在对方下一次加载页面时生效（API 立即生效） | 用户 2026-12-14 要求「superadmin 可以分配、修改其他人能用的页面，保存前要输入 confirm」 | 2026-12-14 | 2026-12-15 起 Audit log 不再能分配（见下一条）
| Audit log 只给主 admin | 上一条：Audit log 是可分配的页面，新账号默认有 | Audit log 和 Users 一样只有主 admin 能看，不能分配给任何人。可分配的页面只剩 Import 和 Ops，新账号默认只有 Import。API 把 `/api/admin/audit-logs` 移到 `owner` middleware（其他 admin 403），导航和 `/admin/audit` 也只给主 admin；已存在账号 `permissions` 里的 `audit` 不再起作用 | 用户 2026-12-15 要求「audit log 也不要给 normal admin 看」：审计日志是用来检查其他 admin 做了什么的，不应由被检查的人看 | 2026-12-15 |
| 闲置 30 分钟自动登出 | 未提出：token 有效 8 小时 | admin 30 分钟没有使用 API 就失效：Sanctum 的 token 验证（`Sanctum::authenticateAccessTokensUsing`）检查 `last_used_at`（没用过就看 `created_at`），超过 `SANCTUM_IDLE_TIMEOUT` 分钟（默认 30，0 = 关闭）返回 401；8 小时上限不变。前端：页面上没有操作（鼠标、键盘、滚动、触控）28 分钟时弹出「Still there?」，可选 Stay logged in 或 Log out；到 30 分钟自动登出，回到登录页并说明原因（`/admin?reason=idle`）。用户在页面上有操作但没有请求 API 时，前端每 10 分钟调用一次 `/api/admin/me`，避免 API 先过期 | 用户 2026-12-15 要求「Auto log out after 30 min no active」：共用电脑上忘了登出时，降低别人用这个登录的风险。API 也检查，不只靠前端 | 2026-12-15 |
| 保留最近 5 次导入（含 Excel 文件），可回滚到其中任何一次 | 上面「导入前预览、比对与回滚」：只保留上一次，只能回滚一步 | 每次上传的原始 Excel 存进数据库 `import_files`（base64，约 1.3 MB 一个；Railway 的磁盘每次部署都会清空，所以不放磁盘）。确认导入后只保留最近 5 次 completed 导入的行、问题记录和文件，更早的删掉；丢弃的导入连文件一起删。Import history 每行有「Excel」按钮下载原文件（`GET /api/admin/imports/{id}/file`，记进 Audit log `import.file_downloaded`），保留的较早导入有「Roll back here」：回滚到那一次，比它新的 completed 导入都标为 `rolled_back`（`POST /api/admin/imports/rollback` 可带 `to`，不带就是上一次）。上线前已有的导入没有文件，只有上线后的新上传才有 | 用户 2026-12-15 要求「Save last 5 imported excel」，并选了「下载 + 可回滚到任何一次」。5 次约 7 MB，在 Supabase 免费额度（500 MB）内 | 2026-12-15 |
| Overview 修正 | — | 集中度图：每一段下方都标百分比（手机上只标 15% 以上的宽段，避免重叠），图例改成固定栏位「百分比 · 台数 · 持牌人」，手机上只截短名字、不截数字；长条和图例之间加一条细线；卡片高度按图例行数计算，去掉多余空白。「Who is building them?」改成每家公司 AC / DC 堆叠，表格多了 AC、DC 两栏（`/api/stats/operators` 每家多了 `units_ac`、`units_dc`）。导航的 Explorer 改名为 **Sites**（网址 `/explorer` 不变，旧链接照样能用） | 用户 2026-12-15：百分比缺、要显示数字、间距怪、要每家公司的 AC/DC、Explore 名称怪 | 2026-12-15 |
| 长表格在容器内滚动、显示密码 | — | Import history、预览里的「Rows with issues」和各州变化表最高约 60vh（各州 24rem），在框里滚动，表头固定。所有密码栏位（登录、新增 admin、设新密码）有眼睛按钮，可切换显示 | 用户 2026-12-15 要求 | 2026-12-15 |
| Sabah / Sarawak 说明 | 只说明「不在 ST 管辖范围」 | Map 页底部新增「Why are Sabah and Sarawak not here?」：ST 管 Peninsular Malaysia 和 Labuan；Sabah 由 Energy Commission of Sabah（ECoS，2023 年成立，依 Electricity Supply Enactment 2024 发 EVCS 执照，2024 年 8 月首批给 EV Connection / JomCharge 和 Gentari）；Sarawak 依州的 Electricity Ordinance（Cap. 50），由 Ministry of Utilities and Telecommunication Sarawak 管理，SESCO（Sarawak Energy）是唯一供电商。Overview 的州图也链接过去 | 用户 2026-12-15 要求「不只说没有 Sabah 和 Sarawak，要给更多知识：为什么、归谁管」。资料 2026-12-15 查证（ECoS 新闻稿、Sarawak LawNet） | 2026-12-15 |
| 和 ST 报表对账 | — | Data Quality 页新增「Why the totals differ from the Energy Commission's own report」：本看板的 AC/DC 台数 + 完全重复行里的台数 = ST 报表的数字（现有数据：4,901 + 45 = 4,946 AC，1,186 + 1 = 1,187 DC，完全对上）。`/api/data-quality` 多了 `reconciliation`（SQL：`exact_duplicate` 的问题记录接回它重复的那一行） | 用户 2026-12-15 提到「和原始来源比对时数据有缺」：差额全部来自 ST 报表把 18 行重复数据算了两次 | 2026-12-15 |
| 持牌人资料照常公开 | — | 公开页面照样显示持牌人名称、地址和执照号，不隐藏 | 用户 2026-12-15 决定：资料本来就由 ST 公开，持牌人都是公司 | 2026-12-15 |
| 充电 bay 数字 | KPI 没有 bay | 导入本来就把 JUMLAH BAY、AC BAY、DC BAY 存进 `bays_total` / `bays_ac` / `bays_dc`，现在加进统计：Overview 关键数字「Charging bays」（AC / DC 分开），`/api/stats/overview` 和 `/api/stats/states` 多了 `bays`、`bays_ac`、`bays_dc`；地图多了「Bays」指标（自己的品红色阶，和其他指标的颜色都不同）和表格栏；Charts 多了 Charging bays、AC bays、DC bays 三个数字（不能按功率档分组，因为功率档来自规格文字，没有 bay）。bay 合计 = AC bay + DC bay，和台数一样用去掉完全重复后的行：现有数据 7,342（4,959 AC + 2,383 DC）；ST 报表的 7,389 多了 18 行重复里的 47 个 bay | 用户 2026-12-15 要求（之前记在「还没做」） | 2026-12-15 |
| Key findings（从信息到知识） | 未提出 | Overview 关键数字下方的「Key findings」卡片：用固定句型，从现有的统计接口算出 5 句话，每次导入后自动更新，每句附上可以看到数字的链接：① 吉隆坡 + 雪兰莪 + 布城占全部台数和 DC 的比例；② 台数最少的 3 个州合计多少，以及没有 DC 的州；③ 最大持牌人的台数、占比和站点数；④ 50 kW 以上 DC 占已分档台数的比例和最常见的充电桩；⑤ 导入月份前 12 个月开始的站点数，和再前 12 个月比较（导入月份之后才开始的执照不算）。纯前端计算（`app/utils/findings.ts`），不加 API、不用外部数据或 AI。2026-12-15 加了两句：⑥ 吉隆坡、雪兰莪、布城以外 DC 比例最高的州（只比较至少 50 台的州，台数太少的比例没有意义），和全国比例对比；⑦ 平均每个站点几台充电桩、几个车位 | 用户和 supervisor 讨论后要把看板从「数据 → 信息」推进到「知识」；用户 2026-12-15 选了推荐的 Key findings（人口覆盖率、国家目标暂不做；AI 问答在 Future work），同日又选了 B5「多几句 Key findings」 | 2026-12-15 |
| 运维报告 PDF | 未提出 | Ops 页「Operations report」卡片新增「Download PDF」：点了之后打开浏览器的打印对话框，页面只剩一份专为纸张排的报告（标题、期间、需要注意的事、摘要、各项检查），黑字白底，不论深浅色模式；选「Save as PDF」即得 PDF，默认文件名为 `evcs-ops-<period>-<date>`。用 `@media print` 和临时的 `body.print-digest`，打印结束（`afterprint`）后复原。不加套件，邮件仍只寄正文 | 用户 2026-12-15 要求 Ops 报告提供 PDF 等其他格式，选了推荐的打印版面（不在服务器生成 PDF，免加 dompdf） | 2026-12-15 |
| 州详情页与两州比较 | proposal 只有州级地图（州详情页、比较都未提出） | 新的公开页面 `/state?name=…&compare=…`（用 query 而不是 `/states/[name]`：静态部署没有动态路由的回退页）。单州：关键数字（DC 比例附全国比例）、「What stands out」6 句（占全国比例与排名、DC 比例和全国比较、持牌人数与最大持牌人、最大的区、近 12 个月新增和前 12 个月比较、平均每站台数），以及持牌人、区、功率档、每月新执照 4 张图（沿用 Charts 页的 builder，外观一致）。选第二个州后多一张对照表（两州 + 全国）、功率组成（各档占该州台数的比例，大小不同的州也能公平比较）和累计站点增长。比较用蓝色和青绿色（分类色第 1、3 格，不用 AC/DC 的蓝橙，以免误会；已跑配色检查，浅色模式青绿对白底低于 3:1，所以加了数值标签、图例和表格）。全国执照数取自 overview，不是各州相加（一个执照可以跨州）。地图点州、排名和表格的链接都改为打开这一页，页上再链接到 Sites。纯前端，沿用 `/api/stats/breakdown` 的 `state` 过滤，不加 API | 用户 2026-12-15 选了 B3（州详情页）和 B6（两州比较），两项合成一个页面：比较是从一个州出发的，放在同一页最顺 | 2026-12-15 |
| Audit log 导出 CSV | 未提出 | Audit log 页的「Download CSV」：`GET /api/admin/audit-logs/export?action=`，只有主 admin 能用，用同一个动作过滤、不分页，按写入顺序由新到旧，details 写成 JSON；开头加 UTF-8 BOM 让 Excel 正确显示，以 = + - @ 开头的格子前加单引号（防 CSV 公式注入，和 Sites 导出共用 `App\Support\Csv`）。下载本身也记进 Audit log（`audit.exported`） | 用户 2026-12-15 选了 D6，方便留存或交给别人看 | 2026-12-15 |
| Admin 自己改密码 | 未提出 | /admin 页「Change password」：`POST /api/admin/me/password`，要输入现在的密码，新密码至少 12 个字符、要输入两次、不能和现在的一样；改好后这个会话保留，同一账号的其他会话登出；每 10 分钟最多 5 次；记进 Audit log（`user.password_changed`）。主 admin 不能在这里改（按钮不显示，API 返回 422），因为它的密码是 `ADMIN_PASSWORD`，每次部署时 `AdminSeeder` 都会重设 | 用户 2026-12-15 选了 D5：之前只有主 admin 能替别人设新密码 | 2026-12-15 |
| About 页 | 未提出 | 公开的 `/about`（导航最后一项，页脚每页都有链接）：数据来源和最后更新日期、每个数字怎么算（白话版 KPI 定义）、清洗规则（沿用 Sites 页的规则说明，不另写一份）、Sabah/Sarawak 说明（沿用地图页的同一个组件）、常见问题。常见问题写明这不是能源委员会的官方网站，避免访客误会；纯前端，不加 API | 用户 2026-12-15 选了 C1：网站对公众开放，访客要能自己看懂数据的来源和限制 | 2026-12-15 |
| 上传 CSV | proposal 只写 Excel 导入 | Import 页也接受 `.csv`：按文件名的扩展名选读取方式（`LicenceImporter::formatFor`），CSV 自动判断分隔符（逗号或分号）、按 UTF-8 读取、开头的 BOM 会跳过；读进来之后和 Excel 走同一套清洗规则、比对和预览。文件内容要和扩展名对得上（`.xlsx` 必须是 Excel，`.csv` 必须是文字），改了扩展名的文件会被拒绝。保留的上传文件照原样下载，CSV 以 `text/csv` 返回；导入历史和 Audit log 的「Excel」字样改成「File」。`evcs:import` 命令也能读 CSV | 用户 2026-12-15 选了 D1：万一 ST 以后只提供 CSV。没有加套件（maatwebsite/excel 本来就能读 CSV） | 2026-12-15 |
| 视觉调整与新 logo | 未提出 | 新 logo：绿到青的渐变方块里一个白色地图定位针，针里一道闪电（"充电桩在哪里"），Header、浏览器图标和加载画面同一个图。页面背景改为 slate-100（深色 slate-950），卡片保持白色（深色 slate-900）并加淡阴影和较圆的角，两者拉开对比。Header 固定在顶部，上方一条绿到青的细线。Overview 标题改成淡绿渐变横幅；关键数字加绿色上边框、数字加粗；重点发现每条加左边框，奇数条时最后一条占满整行。卡片内距从 24px 减到 20px，页面上下距和卡片间距也缩小。市场集中度图例在宽屏分成左右两栏（手机仍一栏），图高随之减少。卡片仍不加图标（2026-12-11 的决定）。只改样式（`app/app.config.ts` 的卡片主题、布局和几个组件），不加套件 | 用户 2026-12-15 反馈：logo 不好看、背景和卡片颜色太接近、空白太多、整体设计有点无聊，要在现有设计上调整 | 2026-12-15 |
| 信任代理取真实 IP | 未提出 | `trustProxies(at: '*')`：信任直接连进来的那一层（Railway 的 edge），客户端 IP 取它追加在 `X-Forwarded-For` 最右边的值，左边伪造的会被忽略。之前所有请求的 IP 都是 Railway 代理的，审计日志的 IP 没有意义，登录限流（5 次 / 分钟，按邮箱 + IP）也等于只按邮箱。前提是 API 只能经由 Railway 的代理访问 | 审计日志需要真实 IP | 2026-12-13 |
| Charts 选图表类型、下载 PNG | 未提出 | Charts 页加「As」选单：Bars、Columns、Line、Cumulative line、Share of total（一条分段长条，6 组以内）。不适合当前数据的类型变灰并写明原因（例如月份不能用横向长条，执照数不能相加所以不能看占比），也不提供堆叠 AC/DC、饼图、双 Y 轴。选择保存在网址 `?chart=`，换分组后不适用就回到默认。每张图卡（Overview、Map、Charts、Ops）加「下载 PNG」：图片按当前浅色或深色模式，印上标题、说明和来源与数据日期，单独发出去也看得懂；表格视图时按钮停用 | 用户 2026-12-13 要求让访客自己选图表、并能下载图片而不只是 CSV；不堆叠 AC/DC 是用户的决定 | 2026-12-13 |
| 无障碍与首屏加载 | 未提出 | 文字对比度按 WCAG AA（4.5:1）：浅色模式的主色和状态色改用 700 色阶（绿、黄用 800），下拉框提示文字改深；深色模式维持 400 色阶。`<html lang="en">`、meta description、导航和分页各有名称、Explorer 展开列有表头、Audit 表格的滚动区可用键盘聚焦。加一个 SPA 加载画面（`app/spa-loading-template.html`），JS 下载完之前不再是空白页。`main` 预留一屏高度，页脚不会在加载时跳动。结果见「无障碍与性能检查」 | 冻结前的质量检查（用户 2026-12-13 同意）；只用一次性的 Lighthouse 和 axe，不加新的依赖 | 2026-12-13 |
| 「服务器正在唤醒」提示 | 未提出 | 任何读取请求（公开统计、admin 的 GET、登录）超过 3 秒还没返回，页首就显示「The server is waking up…」，全部返回后自动消失（`utils/slow.ts`、`useSlowRequests`）。上传、确认等写入请求不算：它们慢是因为文件，不是服务器在睡。用 `role="status"` 让读屏软件也能读到 | Railway 闲置会休眠，第一次请求要等好几秒，页面看起来像坏了；demo 时最容易遇到（用户 2026-12-13 同意） | 2026-12-13 |
| Cloud Run 迁移路径 | repo 里保留 Cloud Run 的 Terraform 和部署 workflow，默认不启用 | `infra/cloudrun/`：Cloud Run 服务（0.5 GB、0–2 实例、新加坡）、Artifact Registry、Secret Manager（值用 gcloud 填，不进 Terraform state）、Workload Identity Federation（GitHub 不存 Google 密钥）。`cloudrun-deploy.yml` 只能手动触发，且变量 `CLOUDRUN_ENABLED` 为 `true` 才运行：把 `main.yml` 推到 GHCR 的同一个镜像复制到 Artifact Registry 再部署，不重新构建。只搬 API，数据库和前端不动；切换方式是改 `PRODUCTION_API_URL` 再重跑 Release。用 `terraform validate` 和 actionlint 检查过，没有真的 apply（没有 GCP 账号） | proposal 的迁移路径；Definition of Done 要求「部署与迁移说明」 | 2026-12-14 |
| 表格下载 CSV、各处的 hover 说明 | 未提出 | 每张图卡（包括放大的弹窗）都有下载按钮：图表视图下载 PNG，表格视图下载 CSV。CSV 读的是表格本身显示的内容，所以每张卡的栏位都一样；UTF-8 加 BOM，千位分隔符去掉，Excel 直接打开就是数字。地图排名的每一行，hover 或键盘聚焦时显示该州占总数的百分比。Ops 页的每个结果徽章，hover 或聚焦时说明原因：测试的通过、失败、跳过数，k6 每个阈值和实测值，每项扫描的结果，以及运行时间 | 用户 2026-12-14 要求；格式选 CSV 而不是 xlsx（用户决定），因为不用加套件，和 Explorer、Charts 的导出一致 | 2026-12-14 |
| 运维日报、周报（含邮件） | 加分项 weekly digest，未排入 | Ops 页新增「Operations report」卡片，可切换 Daily（过去 24 小时）和 Weekly（过去 7 天）：先列出需要注意的事（nightly 没跑或次数不够、最近一次 merge 有失败的测试、k6 没过阈值、某项扫描或健康检查最后一次失败或期间失败过、失败登录 ≥ 5 次），再列 CI 运行次数、测试、k6 p95 范围、各项检查的次数和失败数、导入和回滚次数、admin 登录次数；可下载 Markdown，也可按「Email this report」立即寄给 admin。计算在 SQL 里做（`App\Ops\OpsDigest`，读 `ops_reports` 和 `audit_logs`）。每晚 nightly 跑完后，`ops-report.yml` 用 `OPS_INGEST_TOKEN` 调用 production 的 `POST /api/ops/digest`，寄出日报，马来西亚时间星期一再加寄周报；不新增定时任务。邮件用 Laravel 内建的 SMTP 经 Resend 寄出，不加套件；非机密设置在 Dockerfile 的 production stage，Resend API key 只放在 Railway production 的 `MAIL_PASSWORD`。没有 `MAIL_PASSWORD` 时不寄，页面上的按钮停用并写明原因。没有自己的域名时 Resend 只能寄到注册它的邮箱，所以收件人就是 `ADMIN_EMAIL`。每次寄出都记进 Audit log（`ops.digest_sent`） | 用户 2026-12-14 明确要求（加分项，按 CLAUDE.md 需明确要求才做）：「ops页加日报周报 + send email给admin」，寄信服务选 Resend | 2026-12-14 |
| 导入前预览、比对与回滚 | 未提出：每次上传直接替换全部数据 | 上传后先「待确认」（`pending`）：数据写入并跑完清洗规则，但公开页面不变；同时和当前数据比对：关键数字前后对照（站点、执照、台数、装机 MW、持牌人、Health Score）、各州台数、新增 / 消失 / 改变的执照（按执照号汇总比较持牌人、州、行数、台数、容量，每类最多列 100 条，数量完整）。可疑时警告但不阻止：行数、台数或装机 MW 少 10% 以上，超过 5% 的执照消失，某州台数变成 0，Health Score 降 5 分以上。admin 看完点「导入」（`confirm`）或「丢弃」（`discard`）；和当前导入完全相同的文件（SHA-256）直接拒绝。保留当前和上一次导入的数据，可一键回滚到上一次（当前的标为 `rolled_back`）；有待确认的导入时不能回滚。实现：各次导入的行存在 `site_rows`，`sites` 改为「最新一次 completed 导入」的 view，所有读取代码不变；命令行 `evcs:import` 仍是一步完成（预览加确认） | ST 会持续发布新导出，用户要求导入时要有比对检查和预览；保留上一版是为了传错文件时能马上恢复 | 2026-12-13 |
| 自选图表（Charts 页） | 未指定 | 公开页面 `/charts`：访客选「看什么数字」（充电桩台数、AC、DC、装机 MW、站点、执照）和「按什么分组」（州、区、持牌人、功率档、执照开始月份），可加州和功率档过滤；区和持牌人显示前 N 名（5–30）加「Other」。按月份画折线，其他画横向长条；有表格视图、放大和 CSV 下载，选择存在网址里可分享。后端 `GET /api/stats/breakdown`，分组和数字只能从固定清单选，SQL 计算并按导入缓存。KPI 规则不变：装机 MW 用容量栏，功率档来自解析后的规格、排除 `spec_unparsed`，所以功率档只能配台数（其他数字返回 422，页面上也设为不可选）；月份排除没有有效开始日期的行，空月份补 0。不做饼图和双 Y 轴；保存图表、多个数字同图写进 Future work | 用户要求让访客自己选变量生成图表，讨论后定为公开 | 2026-12-11 |
| 卡片图标 | 未指定 | 图表和表格卡片不加图标 | 标题已说明内容，图标只是装饰，会让画面变杂 | 2026-12-11 |
| 部署方式 | GitHub Actions + Railway CLI，`RAILWAY_TOKEN` 放在 GitHub Secrets | Railway 和 Cloudflare Pages 各自通过 GitHub 集成，从 `main` 自动部署；Railway 开启「Wait for CI」。部署成功后 `staging-smoke.yml` 对 staging 跑 k6 smoke。`main.yml` 只负责把镜像推到 GHCR | 不需要部署 token，少一个密钥；流程更简单 | 2026-12-09 |
| 镜像仓库 | GHCR，镜像 public | GHCR，repo 公开前镜像也是 private | 跟随 repo 的可见性 | 2026-12-09 |
| 区域 | 未指定 | Railway 和 Supabase 都放在新加坡 | 跨区域（Supabase 原在悉尼）时每次请求约 4 秒，同区域后 CI 中 p95 为 268 ms | 2026-12-09 |
| 缓存与 session | 未指定 | 生产环境 `CACHE_STORE=file`、`SESSION_DRIVER=array` | 放在数据库里时，每个请求都要多连一次 Supabase | 2026-12-09 |
| 功率分档 | AC ≤7.4 kW / 11 kW / 22 kW；DC 50–60 kW / 90–180 kW / 180 kW 以上（6 档） | 8 档：AC ≤ 7.4 / 11 / 22 / 22 kW 以上；DC 50 kW 以下 / 50–89 / 90–180 / 180 kW 以上 | 原来的 6 档漏掉约 360 台，其中 DC 低于 50 kW 的有 253 台 | 2026-12-09 |
| 规格与 AC/DC 列矛盾的行 | 未提及 | 规格能解析，但台数和 AC、DC 列不一致的 40 行，也标记 `spec_unparsed`，不进入功率分档 | 分档的总台数和 KPI 保持一致 | 2026-12-09 |
| `date_invalid` 的范围 | 结束早于开始、开始年份 2035，约 20 行 | 结束早于或等于开始（含开始年份 2035），以及年份无法识别（如 `20236`），共 16 行。期限不是 10 年（1 年、7 年各有几行）不算异常 | 只标明显错误，不猜测数据来源方的意图 | 2026-12-09 |
| 公司名合并 | 别名映射表 | 公司名在 SQL 里自动合并：去掉标点、空格、大小写后相同的写法，统一为该公司最常用的写法；只处理真的有多种写法的公司。区名仍用别名映射表 | 映射表要逐家维护；自动合并对新导入的数据同样有效 | 2026-12-09 |
| Data Health Score | 「汇总成」一个分数，未给公式 | 没有「未解决」问题的行占全部源数据行的比例。已修正的问题（`validity_format_fixed`、`licence_prefix_fixed`、`name_alias_applied`）不扣分，其余 5 类扣分 | 修好的问题不该拉低数据质量分 | 2026-12-09 |
| Admin 导入 | 未指定同步或异步 | 上传后在同一个请求里完成导入（完整文件约 6 秒）；同一时间只允许一次导入，第二次返回 409 | Railway 上不跑常驻 worker（CLAUDE.md 的托管约束） | 2026-12-09 |
| 州级地图 | 州级色块地图，标注不含 Sabah、Sarawak | 只画半岛 11 个州和吉隆坡、布城两个直辖区，Sabah、Sarawak、Labuan 不画，在图下文字说明；地图旁加一个按数值排序的州列表，点州名同样下钻到 Explorer。边界取自 Natural Earth（公有领域），简化后 21 KB | 东马整块画成灰色会占去大半画面；吉隆坡在地图上太小，但台数最多，需要列表才看得到 | 2026-12-10 |
| 吉隆坡与布城 | 未提及（源数据把两者都写成州 `WILAYAH PERSEKUTUAN`） | 导入时按区拆成两个「州」：区为 `PUTRAJAYA` 的行归 `PUTRAJAYA`，其余 `WILAYAH PERSEKUTUAN` 行归 `KUALA LUMPUR`（`App\Import\StateName`）。Overview、Explorer、地图、CSV 都用拆分后的名字，州数从 12 变为 13；原始州名不另外保存。不算清洗问题，不写 `import_issues` | 两地是不同的直辖区，合在一起时地图上也无法分开着色。2026-11 导出中区为 PUTRAJAYA 的 32 个站点地址都在布城，其余 744 个都在吉隆坡 | 2026-12-10 |
| 压测数据和环境 | 压本地 docker-compose 环境 | 用 `make-load-dataset.php` 生成 2,600 行合成数据（格式与真实导出相同，约 3% 问题行），真实 Excel 不进 repo；先用 dev 容器导入，再把 API 换成 production 镜像（opcache、关 debug、缓存 config / route）压测。压测时取消限流（所有虚拟用户同一 IP） | dev 容器开着 debug、挂载源码，测出的不是线上会跑的代码 | 2026-12-10 |
| 当前导入的缓存 | 未指定 | `CurrentImport` 把最新一次完成的导入也放进缓存（存为普通数组），导入成功后由 `LicenceImporter` 清掉；命中缓存的请求完全不连数据库 | 压测发现每个请求都新开一次 Postgres 连接查「最新导入」，连接本身的 CPU 开销比请求其余部分还大；改后本机 200 VU 的 p95 从 191 ms 降到 37 ms | 2026-12-10 |
| nightly 的压测规模 | 200 VU（load） | nightly 在 GitHub runner 上 load 用 80 VU、spike 用 120 VU，阈值不变；200 / 300 VU 在本机（12 核）跑，结果见下方「压测结果」 | private repo 的 runner 只有 2 vCPU，k6、API、Postgres 共用，最多约 143 req/s，200 VU 需要约 240 req/s：200 VU 时 p95 为 1.6 s（无错误）。proposal 的验收标准是「k6 在本地容器上达到 p95 < 500 ms」 | 2026-12-10 |
| spike 阈值 | 统一 p95 < 500 ms、错误率 < 1% | load：p95 < 500 ms（整体、统计接口、Explorer 各自）、错误率 < 1%。spike（10 秒内 20 → 300 VU）：错误率 < 1%；峰值期间 p95 < 2 s；峰值过后（恢复期）p95 < 500 ms | 突增时请求在 PHP worker 前排队而不是失败，峰值期间 p95 本机约 0.8 s；spike 要验证的是不出错、能恢复 | 2026-12-10 |
| Admin 认证 | Sanctum，一个账号 | 同上，具体为：只用 bearer token，不用 cookie，8 小时过期；登录每分钟 5 次；账号由 `AdminSeeder` 在每次启动时按 `ADMIN_EMAIL` / `ADMIN_PASSWORD` 创建或更新 | 前端和 API 不在同一域名，token 比跨站 cookie 简单 | 2026-12-09 |
| Admin 页面回到顶部导航 | — | 登录后 admin 页面（Data management、Ops，主 admin 另有 Audit log、Users）接在公开页面后面，中间一条细竖线隔开；头像菜单只留账号信息、Change password、Log out。有 admin 链接时导航的图标只在最宽的屏幕（2xl）显示，1440 px 的笔电不用滚动；更窄时照旧横向滚动，两端淡出加一个不带框的箭头 | 用户 2026-12-16：admin 页面放在头像菜单里很奇怪，放回导航、把滚动弄好看（推翻 v1.6.0 的头像菜单做法） | 2026-12-16 |
| Import 页改名 Data management | — | 页面标题、导航和权限名称都叫 **Data management**（权限代码仍是 `imports`）；上传区块叫「Upload a licence export」。登出时这个页面是登录页，浏览器标题改为「Log in」（原来显示 Import）。预览里的列表、按钮和对话框用 licence 不用 row（**Add a licence**、**Correct licence …**、**Leave this licence out**；Audit log 动作名改为 Licence corrected / left out / added），导入行数写成「licence records」（一个执照有几个站点就有几行，所以不能直接叫 licences）。列表默认显示这次导入的全部执照（`GET /api/admin/imports/{id}/rows?show=all`），用下拉选单筛选 Needs attention、各问题类型、已修正、已排除、已新增 | 用户 2026-12-16：页面能上传、修改、新增，不只是导入；用户看的是执照不是行；打开 Update 时只看到问题行不直观 | 2026-12-16 |
| Audit log 和 Users 也能给其他 admin | 一个 admin 账号；12/14–12/15 决定账号管理和 Audit log 只属于主 admin | Users 页的 Pages 现在有 4 项：Data management、Ops、Audit log、Users（`User::PAGES`，API 用 `page:audit`、`page:users` 中间件，取代只认主 admin 的 `owner` 中间件）。主 admin 保持不变：永远有全部页面，它的账号和页面没有人能改，也不能停用（`UserUpdateController` 返回 422）。拿到 Users 的 admin 可以新增、改名、设新密码、停用别的 admin，但不能改自己的账号（403，改密码用账号菜单的 Change password），也只能给或拿走自己有的页面：给自己没有的页面返回 422，自己没有的页面在对方身上原样保留（`User::canManage`、`User::grant`）；页面上自己没有的页面勾选框是灰的。Users 页的说明改成两行，写明主 admin 为什么不能改 | 用户 2026-12-17：Data management 和 Ops 之外，Audit log 和 Users 也要能给；同时要求「superadmin 保持现状，没有人能改他的权限，他永远权力最大」 | 2026-12-17 |
| 上传时可选 merge 或 replace | 每次上传 ST 的完整导出，整份替换线上数据 | 有线上数据时，上传前选 **Merge into the live data**（默认）或 **Replace the live data**（`POST /api/admin/imports` 的 `mode=merge|replace`，API 默认 `replace`，`evcs:import` 命令也是替换）。Merge：文件里的执照新增，或把线上同一执照号的所有行换成文件里的；文件里没有的执照，把线上的行连同它们的问题记录和修正、排除、新增原样复制过来（`LicenceImporter::keepLive`，行号排在文件的行后面；持牌人合并和重复执照号两条整批规则复制后重跑）。修正带到下次（CarriedFixes）只处理文件里有的执照。`imports.merge` 记下来源导入、保留的执照数和行数，预览顶部显示「N licences not in this file kept」，Audit log 记 `kept_licences`。Health Score 把保留的行算进源数据行。比较照旧对线上数据，所以 merge 时「no longer in the file」是 0。要删除执照：用 Replace 上传完整导出，或在预览里 Leave out | 用户 2026-12-16：上传不要再整份覆盖，要 merge（例如只拿到部分执照的文件）。和 proposal 不同：proposal 把 ST 导出当完整名册整份替换；改成 merge 后，ST 撤销的执照不会自动消失，所以保留 Replace 给完整导出用，demo 也用 Replace | 2026-12-16 |
| 充电桩规格用数字填 | — | 新增和修正执照时，规格栏不再是自由文字：每种充电桩一行，填 kW、选 AC/DC、填台数，可加多行；前端写成导出的格式（「22kW AC : 2 unit, 60kW DC : 1 unit」，`App\Cleaning\ChargerSpecParser` 能读），并按这些行自动填 AC 台数、DC 台数和装机容量（仍可手改）。已有的规格读不出来时先显示原文字，可点「Enter it as numbers instead」改用数字。解析和格式化在 `web/app/utils/chargerSpec.ts`，规则与 API 的解析器相同 | 用户 2026-12-16：规格文字难写，让用户填数字就好；也避免手填后马上被标为 spec_unparsed / kw_mismatch | 2026-12-16 |
| 深色模式底色亮一级 | Nuxt UI 默认（卡片 slate-900、页面 slate-950） | 卡片 slate-800、页面 slate-900；浮起的面（菜单、徽章、hover）取 slate-800 和 slate-700 的中间值，弱化文字仍有 4.5:1；边框 slate-700。图表的深色底色同步改成 `#1e293b`，分类色在新底色上重跑 dataviz 校验：全部通过（色弱最差 ΔE 11.5、正常视觉 19.6，深红和紫对底色低于 3:1，和以前一样靠标签和表格补足）；「Other」灰色调亮为 `#4a5568`，在新底色上仍然是退后的颜色 | 用户 2026-12-16：深色模式的容器太黑 | 2026-12-16 |
| Ask the data 可以追问 | 一问一答，每个问题独立 | Ask 页变成对话：答案按顺序排在上面，输入框在下面，有 **New conversation** 按钮。对话只存在页面里（重新加载或 New conversation 就清掉），服务器不存。追问时前端把最近 3 组问答作为 `history` 一起送（`POST /api/ask` 可选 `history`：最多 6 条，`role` 只能是 `user` 或 `assistant`，每条最多 1,000 字；前端把旧答案截到 600 字，`askHistory`）。API 把它们放在系统提示和新问题之间，只放文字，不重放工具调用；系统提示加一条：旧对话只是上下文，数字仍须重新用工具查。工具仍只有两个只读的。每个追问算一个问题（每日上限、每分钟 5 个照旧）；缓存键包含对话，所以同一句话在不同对话里不会拿到别的答案 | 用户 2026-12-17：AI 只能一问一答，要可以追问。只送最近 3 组并截短，控制每次请求的 token 和费用；不存在服务器，问题仍不保存 | 2026-12-17 |
| Totals 开关：Match ST's report / Cleaned | 只有清洗后的数字（sites = 去掉完全重复后的行）；和 ST 报表的差别只在 Data Quality 页解释 | 公开页面（Overview、Sites、Map、Charts、State、Ask）导航下方有 **Totals** 开关，默认 **Match ST's report**：按 ST 报表的算法，导出的每一行都算，`exact_duplicate` 的行再算一次，数字和报表完全一样（现有数据 2,531 行、AC 4,946、DC 1,187、bay 7,389 / 5,004 / 2,385、209.3 MW）；**Cleaned** 就是原来的数字（2,513 行、AC 4,901、DC 1,186）。完全重复行不存，所以新增 view `sites_as_reported`：`sites` 加上每条 `exact_duplicate` 问题指向的那一行（用重复行自己的行号，id 取问题 id 的负数），Sites 列表里这些行带 Exact duplicate 标记。API 用 `?view=st|cleaned`（默认 `cleaned`，原有客户端不变；`App\Stats\StatsView` 每个请求一份，`stats.view` middleware 设定，缓存键含 view，`meta.view` 回报），统计、`/api/sites`、导出和 `POST /api/ask` 都跟着。前端记住访客的选择（localStorage），链接里的 `?view=` 优先。功率档仍不含 spec_unparsed、趋势仍不含 date_invalid：那些行没有功率档或开始日期可归类，两种算法都一样。Data Quality 和管理页不变 | 用户 2026-12-17：评审很在意数字和 ST 原本的看板一致；选默认 Match ST，范围是公开页面。和 proposal 的 KPI 定义不同：proposal 的 sites 去掉完全重复行，现在这是 Cleaned，默认改为 ST 的算法 | 2026-12-17 |
| 没套用的旧修正可以选择照样套用 | 下次上传只把修正套用到原始值完全没变的行；ST 改过该行任何一栏，修正就列为 not applied，新数据为准，admin 只能在下面的列表里手动重做 | 仍然默认以新数据为准，但「not applied」里的修正（改值）和排除，若该执照在新导入里只有一行，记下那一行（`source_row`），旁边有按钮 **Apply my fix anyway** / **Leave it out anyway**：`POST /api/admin/imports/{id}/carried/apply` 把旧修正的目标值改到那一行（或排除它），规则重跑，这条移到 applied 列表并标 `by_admin`，审计日志记为 row_edited / row_excluded 加 `applied_anyway`。之后照一般修正记住，下次上传同样的行会自动套用。admin 加的行若新导出已有该执照，不提供按钮（再加会重复） | 用户 2026-12-17：ST 改了别的栏（如地址）时修正也被丢掉，要让 admin 自己选要不要留 | 2026-12-17 |
| Overview 数字卡两行、卡片图标、4pt 间距 | Overview 7 张数字卡宽屏时排一行，较挤；图表卡和数字卡只有文字标题 | Overview 分两行：上面 3 张大卡（Charging units、Installed capacity、Sites），下面 4 张小卡（Charging bays、DC share、Licences、Licence holders）；手机上 Charging units 占满一行，其余两两一排。`KpiTile` 加 `icon` 和 `size="lg"`，`ChartCard` 加 `icon`；Overview、State、Data Quality、Map、Ops 的数字卡与图表卡，以及 Data Quality、About 的区块标题都加 Lucide 图标（装饰用，`aria-hidden`）。间距维持 Tailwind 的 4px 网格，把 8 处 2/6/10px 改到网格上；另外 3 处（图标对齐第一行文字的 `mt-0.5`、Sites 表头对齐按钮的 `-mx-2.5`）是对齐用，保留 | 用户 2026-12-17：问能否用 4/8pt 网格，选维持 4pt、修掉不在网格上的；数字卡选 3 大 + 4 小；容器加图标 | 2026-12-17 |
| Overview 顺序与开关标签 | Key findings 在数字卡下面、图表上面；开关前有文字「Totals:」 | Overview 顺序改为：数字卡、图表、Key findings（页脚之前）。开关前的「Totals:」换成计算器图标（`aria-hidden`，开关本身仍以 “Which rows the totals count” 为读屏名称）；Data Quality 的说明不再写 “Totals:” | 用户 2026-12-17：「Totals」字眼可以换掉或去掉；先看数字和图表，结论放最后 | 2026-12-17 |
| 统一页面标题、入场动画、图标放大、集中度 legend 间距 | 页面标题有三种样式（Overview 的绿色横幅、About/Ask/State 的另一种渐变加边框、Sites/Map/Charts/Data Quality 无横幅且字较细）；页面出现时没有动画 | 新组件 `PageHeader`：所有公开页面同一种标题横幅（Overview 的样式），右边可放操作（Sites 的 Export CSV、State 的选单）。入场动画：页面各区块依次淡入并上移 8 px（每块错开 100 ms，0.8 s；2026-12-18 应用户要求放慢，原为 50 ms、0.45 s），数字卡逐张出现（`.page-reveal`、`.reveal-stagger`，`main.css`）；系统要求减少动态效果时、打印时都不播；图表本来就有 ECharts 的生长动画。数字卡图标放大（小卡 36 px 底框 / 20 px 图标，大卡 48 / 24 px）。集中度图分隔线到 legend 与 legend 到卡片底边同为 34 px（宽屏量得 34 / 34，手机 34 / 36） | 用户 2026-12-17：图标大一点、legend 上下间距一致、找出其他不一致、点开页面时要有动画 | 2026-12-17 |
| 数字卡变矮、宽度不变 | 图标底框单独占一行，数字排在它下面，大卡在宽屏高 170 px | 宽屏（lg 以上）图标放在标签和数字的右边、跨两行，不再增加卡片高度；大卡内边距 24 → 20 px。实测：Overview 宽屏大卡 170 → 134 px、小卡 126 → 110 px，平板大卡 170 → 158 px，宽度都不变。平板和手机上数字仍占整行（否则「209.1 MW」会被图标挤成两行）；说明行一律占整行。任何宽度都没有变高 | 用户 2026-12-18：卡片高度小一点、宽度不变 | 2026-12-18 |
| 一轮界面一致性修改 | 用户 2026-12-18 列出 9 点：集中度图 legend 上下间距太大；放大和关闭按钮要有 hover 动画；Key findings 卡片和链接要有 hover 效果、链接不要下划线；表头字太小；圆角不一致；Sites 的导出按钮要和 Charts 页的下载按钮一致；黑色按钮改绿色；下载图标不直观；Data Quality 的「仍标记」和「已修复」要分开 | 集中度图：legend 自身内边距设为 0，分隔线到 legend 与 legend 到卡片底边实测 26 / 30 px（原 34 / 34，下方含卡片 20 px 内边距）。放大按钮 hover 时放大，所有弹窗的关闭按钮 hover 时转 90°（`app.config` 的 modal，全站统一；弹窗本来就有淡入缩放）；系统要求减少动态效果时不播。Key findings 和州页面「What stands out」的卡片 hover 时上浮、变浅绿并加阴影；动作链接（Key findings、Map 排行）不加下划线，hover 时变粗，箭头右移。句子中的普通链接仍保留下划线（只靠颜色区分链接不符合无障碍要求）。Sites 表的排序表头从 xs 改为 sm，和不能排序的「Cleaning flags」、其他表格的表头一样大。圆角统一为：卡片、弹窗、页面标题 12 px（xl）；卡片内的框 8 px（lg）；按钮、输入框、徽章 6 px（md）；长条和圆点全圆，写在 `app.config.ts`。所有下载按钮统一为绿色外框 + 下载图标（`i-lucide-download`）：Sites 的「Export CSV」改名「Download CSV」，与 Charts 页一致；图表卡的下载按钮加文字「PNG」/「CSV」；Ops 报告、Audit log、导入文件的下载按钮同样处理。Chart/Table、地图指标、Ops 报告期间这些切换按钮，选中的从黑色改为绿色。Data Quality 的规则分成两个框：「Still flagged」琥珀色、「Fixed during import」绿色，各有说明和合计；Data Quality 问题表、Sites 和导入预览里「已修复」的徽章也改为绿色，与之一致。图表卡标题在窄屏时按钮换到标题下面，不再把标题挤窄。其他灰色外框的次要按钮（如 Log in、Reset、Cancel）保持灰色，只有主要操作和选中状态用绿色。提示框里的行内按钮（导入预览「没有套用的修正」里的 Apply my fix anyway / Leave it out anyway）改用提示框同色的淡底按钮（warning soft），不再是白底灰框，以免在琥珀色框里太突兀 | 用户 2026-12-18 的反馈，并要求同样的问题在别处一起改、保持一致 | 2026-12-18 |
| 背景加深、Ask 改成聊天、admin 页面一致 | 页面背景 slate-100（深色 slate-900）和卡片差别小；Ask 每轮是一张大卡片，问题在卡片里，输入框不固定；admin 页面的标题没有横幅、卡片标题没有图标 | 背景：浅色 slate-200，深色介于 slate-900 和 slate-950 之间（`.page-surface`，`main.css`）。直接在背景上的灰色小字（页脚、说明、页面标题）改用深一级的灰色（浅色 neutral-600），保持 4.5:1 对比度；卡片里的字不变（原来 slate-100 上的灰字只有 4.34:1，这次一并修正）。Ask 改成一般聊天的样子：对话在上、最早的在最上面；你的问题是右边的绿色气泡，AI 回答在左边，带「AI generated」、提醒和所用数字；送出后立即显示问题和「Looking up the figures…」，失败时问题放回输入框；输入框固定在视窗底部（Enter 送出，Shift+Enter 换行），下面是剩余次数和 New conversation；没有对话时显示示例问题。admin 四页改用同一个 `PageHeader`（Ops 的 Refresh、Users 的 Add admin 放右边），所有 admin 卡片标题加图标，与公开页面一致；`PageHeader` 的文字区会伸缩，按钮留在右边。检查方式：本地完整环境，浅色和深色各截了 8 个公开页面和 4 个 admin 页面，Ask 用假回答截了空白、等待、对话三种状态（宽屏和手机）；没有控制台错误。完整 E2E 36 个通过（Ops 那个要 CI 的 token，CI 跑） | 用户 2026-12-18：检查深色模式和 admin 页面；AI 页面要像一般 chatbot，问题在下面、历史在上面；背景要深一点 | 2026-12-18 |
| Totals 开关改名 Original；Original 下 licences 按行数算 | Totals 开关的「Match ST's report」显示牌照号去重后的数（2,522），和上传的行数（2,565）不一样，看的人会以为数据少了 | 开关标签改为 **Original**（`?view=st` 不变）。Original 下 licences 也按行数算（`count(*)`，每一行是一条牌照记录，和 ST 报表一样），所以等于 sites；Cleaned 仍是不重复的牌照号。`App\Stats\StatsView::licencesSql()`，Overview、States、Breakdown 都用它；About 的定义、Data Quality 的说明、README、CLAUDE.md 一起改 同日再改：开关前面加数据库图标和「Data」字样，选项写成 **Original data** / **Cleaned data**（手机上只写 Original / Cleaned），一看就知道是在选数据，原来的计算器图标看不出意思 | 用户 2026-12-18 的要求：原始口径就按行算、开关写 Original；开关要一看就知道是在讲数据 | 2026-12-18 |
| 每天自动检查 ST 网站的新数据 | 没有提出：proposal 只有 admin 手动上传 ST 导出的 Excel | 新 workflow `st-check.yml`（每天 7:00 MYT，也可在 Data management 页按「Check ST now」立即运行，经 GitHub API 触发，`App\Ops\StCheckRunner`）：`web/scripts/fetch-st-export.mjs` 用无头 Chromium 打开 ST 网站嵌入的 Looker Studio 报表，把表格请求的每页 500 行改成一次取全部，从报表自己的数据回应读出 15 栏（不靠滚动页面），检查栏数、行数、牌照号和数字栏后写成 ST 栏名的 CSV，POST 到 staging 和 production 的 `/api/ops/st-check`（`OPS_INGEST_TOKEN`）。API 在一个最后回滚的交易里像上传一样暂存并比较（`App\Import\StWebsiteCheck`），所以不会动到 admin 正在审核的待确认导入；只存比较的数目（表 `st_checks`），有变化时另存那份 CSV（只留最新一份）。Data management 页顶部的「New data on ST’s website」卡片：有变化时显示新增 / 移除 / 变更的牌照数和「Review changes」（把那份 CSV 像 replace 上传一样暂存，进入原有的审核与确认流程，审计记为 `import.staged`，`source` 为 ST website check）；没变化时显示「No changes」，按钮「Check ST now」（审计 `import.st_check_started`）。抓取失败：workflow 把原因 POST 过去，API 存下并立即发邮件给 `ADMIN_EMAIL`（`StCheckFailedMail`，需 `MAIL_PASSWORD`），卡片显示红色提示和 GitHub run 链接。实测：抓取约 10 秒、2,565 行；比较约 4 秒、峰值 33 MB。回滚的暂存会用掉导入编号，所以之后的导入编号会跳号 | 用户 2026-12-22 要求：每天早上到 ST 网站取数据，有变化让 admin 按按钮比较，没有变化按钮改成重新检查，并要有失败提醒。范围外功能，展示当天提出；在独立 branch 完成，展示后才上 production。需公司确认可以自动读取 ST 网站 | 2026-12-22 |
| Original data 也算 admin 排除的行 | admin 在导入预览排除一行时，只在 `row_excluded` 记录留下牌照号、持有人、州、单元数和原因，整行删掉；Original data 只把完全重复的行再算回去 | 2026-12-22 用户决定（展示当天）：Original data 要跟 ST 报表一样算导出的每一行，包括 admin 排除的行。原因：production 用 ST 现在的 2,565 行导入，但 admin 排除了 20 行（13 行牌照过期、6 行重复、1 行过期后已续期），Original data 因此比 ST 网站少 47 个单元（6,177 对 6,224）、53 个 bays，看起来对不上。做法：排除的行整行存进新表 `excluded_site_rows`（和 `site_rows` 同栏位、同 id 序列，`App\Import\ExcludedRows`），`site_rows` 照旧删掉，所以清洗、比较、carry-over 等写 `site_rows` 的代码都不用改；`sites_as_reported` 多加一段 union 读当前导入的排除行；编辑当前数据、merge 导入会一起复制，discard 和超过 5 次的旧导入会一起删。之前排除的行在部署时由 migration 从当前和待确认导入保留的 Excel 重新读回，按 `row_excluded` 的 fingerprint 对上才补（`php artisan evcs:restore-excluded-rows --all` 可补其他保留的导入）。Data Quality 的对账表多一行「Rows left out by an admin, counted again」。Cleaned data 不变。统计缓存版本升到 3。 |
| 邮件改走 Resend 的 HTTPS API | 运维日报 / 周报邮件用 Laravel 内建的 SMTP 经 Resend 寄出（`smtp.resend.com:465`） | 2026-12-22 用户发现没有每天收到邮件。查 nightly 记录：自 2026-12-14 起，每晚请 production 寄日报都等 60 秒超时（`curl: (28) Operation timed out`，重试 5 次），一封都没寄出；那一步只发 warning，所以 CI 没变红。原因：Railway 只有 Pro 方案（每月 US$20）才开放对外 SMTP（465 / 587 端口），连接被挡后一直卡住。改法：新增 `App\Mail\ResendApiTransport`（Laravel `Mail::extend`，mailer `resend_api`），用 Laravel 自带的 HTTP client 调用 Resend 的 `POST https://api.resend.com/emails`，同一个 API key（`MAIL_PASSWORD`），不加套件，Railway 设定不用改；`api/Dockerfile` 的 production stage 改成 `MAIL_MAILER=resend_api`，删掉 SMTP 的 host / port / user。ST 检查失败的通知邮件和 Ops 页「Email this report」同样受影响，一起修好。 |
| Original data 用导出时的值 | v1.8.4：Original data 用 admin 修正后的值、也算 admin 新增的行；被修正或排除的行如果被别的行完全重复，重复的那几行用修正后的值或不算 | 2026-12-22 用户决定（展示当天）：Original data 要完全是 ST 导出的样子，修正后的值只放在 Cleaned data。原因：v1.8.4 后 Original data 总数和 ST 一样（6,224 units、7,486 bays），但 AC / DC 是 5,025 / 1,199，ST 是 5,029 / 1,195，MW 是 210.49，ST 是 211.70，差别来自 admin 修正过的 18 行。做法：`excluded_site_rows` 改名 `original_site_rows`（`App\Import\OriginalRows`），admin **第一次**修正或排除一行之前，先把那行照导出的样子存进去（再改也不覆盖；admin 新增的行不存）。`sites_as_reported`：没被改过的行来自 `sites`，被修正或排除的行来自 `original_site_rows`，不算 `row_added` 的行，完全重复的行用被重复那一行导出时的值。修正过又排除的行，`row_excluded` 记下导出时的 fingerprint（之前记的是修正后的，下次上传就对不上）。migration 从保留的 Excel 补回当前和待确认导入里修正过的行（命令改名 `evcs:restore-original-rows`）。Data Quality 对账表加两行：「Rows corrected by an admin, as exported」（导出值减修正值）和「Rows added by an admin, not in the export」（减掉）。统计缓存版本升到 4。本机用 ST 现在的 2,565 行、production 的 18 个修正和 20 个排除模拟：补回前和 production 一样（AC 5,025、DC 1,199、210.49 MW），补回 18 行后 AC 5,029、DC 1,195、7,486 bays、211.70 MW，和 ST 网站完全一致。 |

## 数据清洗：实测结果

2026-11 导出文件（2,531 行）的实际导入结果，即每条规则影响的行数。规则定义见 proposal「数据清洗规则」，和上表的调整。

| 规则 | 行数 | 类型 |
| --- | --- | --- |
| `duplicate_licence`：执照号重复（去掉完全重复的行、统一执照号格式之后） | 50 | 扣分 |
| `exact_duplicate`：除 `BIL.` 序号外所有列都相同，每组只保留第一行 | 18 | 扣分 |
| `spec_unparsed`：规格文本无法解析（75），或与 AC、DC 列矛盾（40） | 115 | 扣分 |
| `kw_mismatch`：规格算出的 kW 与容量列不一致（0.1 kW 以内视为四舍五入） | 25 | 扣分 |
| `date_invalid` | 16 | 扣分 |
| `validity_format_fixed`：有效期缺分隔符、两位年份 | 7 | 已修正 |
| `licence_prefix_fixed`：`D_EVCS`、`D-VCS`、`EVCS` 等后缀，号码和括号之间缺空格，统一为 `LA a/b/c/d (D-EVCS)`；其他格式保持原样 | 27 | 已修正 |
| `name_alias_applied`：公司名 140 行（15 家公司），区名 29 行 | 169 | 已修正 |

清洗后：站点 2,513 · 唯一执照 2,488 · 充电桩 6,087 台（AC 4,901 / DC 1,186）· 装机 208.26 MW · 持牌人 310 家 · Data Health Score 92.5。和 proposal「原始规模」的差额，来自删除的 18 行完全重复数据和公司名的合并。

功率分档只统计规格能解析的行（5,787 台）；`spec_unparsed` 行的 300 台单独列出，两者合计等于总台数 6,087。

完整导入约 6 秒，内存峰值约 50 MB，远低于 Railway 的 0.5 GB。

## 已完成的部分

**数据导入**：`php artisan evcs:import <文件>` 或 Admin 上传。分块读取，8 条清洗规则各是一个类，都有单元测试。每次导入整体替换站点数据，并记录一个批次（每条规则的行数、Health Score）和每条问题记录。文件不合格时整体回滚，原有数据不变。

**API**（全部公开只读，限流，按导入批次缓存；字段说明见 README 和 `/docs/api`）：

- Overview / 地图：`/api/stats/overview`、`states`、`operators`、`power-bands`、`trend`
- Explorer：`/api/sites`（搜索、按州 / 区 / 运营商 / 功率档过滤、排序、分页，每行带清洗标记）、`/api/sites/filters`、`/api/sites/export`（CSV）
- Data Quality：`/api/data-quality`、`/api/data-quality/issues`
- Admin（需要登录）：`/api/admin/login`、`logout`、`me`、`imports`（上传与历史）

**测试与 CI**：每个 PR 跑 Pint、Larastan、`composer audit`、Pest（Postgres）、前端 lint / typecheck / Vitest、镜像构建 + Trivy、Gitleaks、docker-compose + Playwright + k6 smoke。目前 144 个 Pest 测试，后端覆盖率在导入 PR 时为 97.7%。

**部署**：

- API：https://vincent-poc-production.up.railway.app
- 前端：https://evcs-dashboard.pages.dev
- production API：https://steadfast-creativity-production-5d1c91d0.up.railway.app
- production 前端：https://evcs-dashboard-prod.pages.dev
- CloudOps：登录后的 `/admin/ops`（公开报告站 2026-12-11 停用）

2026-12-09 已通过 Admin 上传接口把完整文件导入 staging（导入 #1，Health Score 92.5）。

**前端**：

- Overview：6 个关键数字和 4 张图，每张图都能切换成表格
- 州级地图：按台数、AC 台数、DC 台数、装机容量或站点数着色（每个指标一种颜色，深色模式下反转），可以缩放和拖动（有「Reset view」），旁边是排名列表；点州或州名进入已按该州过滤的 Explorer
- Data Quality：Data Health Score 和读入 / 导入行数；每条清洗规则影响的行数，分「仍标记」和「导入时已修正」两组；问题记录列表，可按规则过滤（规则保存在网址中），每条链接到 Explorer 中对应的站点；完全重复的行标为「未导入」
- Admin：登录（token 存在 sessionStorage，关闭标签页即失效）、上传 Excel 导入、导入历史；页面不放在导航栏，从页脚进入，并设为 noindex
- Explorer：搜索、按州 / 区 / 运营商 / 功率档过滤、排序、分页，每行显示清洗标记，展开可看地址、规格和车位；过滤条件保存在网址中，可直接分享，地图下钻也用它；导出 CSV 时带上当前的过滤条件

## 压测结果

本机（Docker Desktop，12 核），production 镜像，2,600 行合成数据，2026-12-10：

| 测试 | 规模 | 请求 | p95 | 错误率 |
| --- | --- | --- | --- | --- |
| load | 200 VU，保持 2 分钟 | 50,995（241 req/s） | 37 ms（统计接口 38 ms，Explorer 40 ms） | 0 % |
| spike | 20 → 300 VU（10 秒内） | 21,956 | 峰值期间 32 ms，恢复期 47 ms | 0 % |

GitHub runner（2 vCPU）上的 200 VU：p95 1.6 s，143 req/s，0 % 错误，因此 nightly 改用 80 / 120 VU（见上表）。

## 无障碍与性能检查

2026-12-13，本机 production 构建（brotli 压缩），Lighthouse 12（移动端、慢速 4G 模拟）；axe-core 4.14（WCAG 2 A/AA 和 best-practice），浅色和深色各跑一次，包括登录后的 Import、Audit log、Ops。

| 页面 | 修改前（性能 / 无障碍 / SEO） | 修改后 | 修改后 FCP · LCP · CLS |
| --- | --- | --- | --- |
| Overview | 52 / 96 / 91 | 79 / 100 / 100 | 1.2 s · 4.1 s · 0 |
| Explorer | 52 / 92 / 91 | 71 / 100 / 100 | 1.3 s · 4.3 s · 0.088 |
| Map | 52 / 96 / 91 | 81 / 100 / 100 | 1.2 s · 4.3 s · 0 |
| Data Quality | 50 / 92 / 91 | 82 / 100 / 100 | 1.2 s · 4.2 s · 0 |
| Charts | 56 / 91 / 91 | 78 / 100 / 100 | 1.2 s · 4.5 s · 0 |
| Import（登录页） | 56 / 92 / 54 | 84 / 100 / 63 | 1.2 s · 4.1 s · 0 |

「修改前」是未压缩的本机服务器；staging（Cloudflare，有压缩）修改前是 Overview 59、Explorer 58，FCP 4.5–5.2 s，CLS 0.12–0.22。Best practices 修改前后都是 100。Import 页的 SEO 63 是故意的：admin 页设了 `noindex`。axe 修改后 8 个页面 × 2 种模式都是 0 个问题。

还没改的：LCP 约 4 s，主要是首屏要下载约 570 KB（压缩后）的 JS 和 CSS，其中最大的块是 Nuxt UI、Vue 和 ECharts。要再降，得把 ECharts 改成按页面加载，冻结前不做，写进 Future work。

## 发布记录

| 版本 | 日期 | 结果 |
| --- | --- | --- |
| `v1.0.0` | 2026-12-11 | 失败，未部署：`release.yml` 的检查步骤缺少 `actions: read` 权限，查 PR 的 CI 结果时返回 HTTP 403。已修复（PR #24）。同一天 `composer audit` 发现 `laravel/framework` 13.45 的 6 个中等级别安全公告，已升级到 13.46（PR #25）。tag 不重用，下一次发布为 `v1.0.1` |
| `v1.0.1` | 2026-12-11 | 成功：检查、部署（`release` → `a71a231`，前端上传到 `evcs-dashboard-prod`）、验证（`/api/ping` 返回该 commit、`/health`、前端指向 production API、k6 smoke）全部通过。随后在 production Admin 页导入完整文件：导入 #1，2,531 行读入、2,513 行导入，Health Score 92.5，13 个州，CORS 正常 |
| `v1.1.0` | 2026-12-11 | 成功（验证步骤重跑一次）：带上 v1.0.1 之后的改动（Header logo 与 Log in / Log out、卡片放大与表格滚动、地图 AC 与配色缩放、市场集中度图、CloudOps 页 `/admin/ops` 与 `ops_reports` 表）。检查、部署通过，`/api/ping` 返回 `caaefab`、`/health` 正常；k6 smoke 第一次 p95 571 ms（0 错误），原因是刚部署完的冷启动加上 runner（美国）到新加坡的网络往返，只重跑验证步骤后 p95 264 ms 通过。之后 smoke 先预热再计时（见决定表「smoke 预热」）。CI 摘要随后成功送到 staging（200）和 production（201） |
| `v1.2.0` | 2026-12-13 | 成功，一次通过：带上 smoke 预热和 Charts 页（`/api/stats/breakdown`）。smoke 先预热 10 次再计时，p95 287 ms |
| `v1.3.0` | 2026-12-14 | 成功，一次通过（`release` → `18d92f9`）：带上导入预览、比对与回滚（`sites` 改为 `site_rows` 上的 view，migration 在 production 上执行后原有导入照常显示）、audit logs、信任代理取真实 IP、Charts 图表类型与 PNG 下载、无障碍修正与加载画面、「服务器正在唤醒」提示、架构图、runbook、Cloud Run 迁移路径。smoke p95 239 ms。冻结前的最后一个版本 |
| `v1.4.0` | 2026-12-15 | 成功：带上 v1.3.0 之后的改动（运维日报与周报邮件、多个 admin 账号与页面权限、导入前修正问题行、充电位数据、Overview key findings、运维报告 PDF 等，PR #44–#56） |
| `v1.4.1` | 2026-12-15 | 成功：带上设计更新与新 logo（PR #57） |
| `v1.5.0` | 2026-12-15 | 成功，一次通过（`release` → `5f6df10`）：带上更多 key findings、审计日志 CSV、admin 自己改密码、About 页、CSV 上传、州详情页与两州比较、修正带到下次导入、编辑上线数据与新增行（PR #58–#65）。两个新 migration（`imports.carried_fixes`、`imports.edit_of`）在 production 上自动执行。验证：`/api/ping` 返回该 commit、`/health` 200、前端 200，k6 smoke p95 346 ms |
| `v1.6.0` | 2026-12-16 | 成功，一次通过（`release` → `d73c159`）：带上 Ops 页调压测人数、用 AI 问数据（Gemini，production 每日上限 300）与错误日志、demo 脚本、头像菜单取代过长的导航栏、Ops 页与 Import 上传区的设计统一、Dependabot 更新（PR #68–#78）。验证：`/health` 200、前端 `/ask` 200、`/api/ask` 已开启；在 production 问「DC 台数最多的州」，答 Selangor 326 台，与统计接口一致；k6 smoke p95 118.5 ms，0 错误 |
| `v1.6.1` | 2026-12-16 | 成功，一次通过（`release` → `f86eaff`）：导航栏横向滚动不显示滚动条（两端渐隐加箭头）、Overview 市场集中度图的 legend 按卡片宽度排版不再重叠并去掉与图条重复的百分比、Import 页「Edit / Change the live data」统一改叫「Update」（PR #79–#82）。验证：`/api/ping` 返回 `f86eaff`、`/health` 200、前端 200；在 production 前端 700 px 截图确认 legend 单栏无重叠、导航滚动区已上线、新文案已在构建里；k6 smoke p95 304.6 ms，低于 500 ms |
| `v1.6.2` | 2026-12-16 | 成功，一次通过（`release` → `c431ca1`）：图表分类色第 3–5 格改为青绿、深红、紫，任何两色对红/绿色弱都分得开（最差 ΔE 浅色 12.2 / 深色 11.5）；市场集中度条变细、段间 2 px 间隔、百分比加粗、「Other」改浅灰、上方加「Top 5」括号，Charts 页组成条同样式（PR #83–#85）。验证：`/api/ping` 返回 `c431ca1`、`/health` 200；production 前端截图确认新配色和新条已上线；k6 smoke p95 280.5 ms |
| `v1.6.3` | 2026-12-16 | 成功，一次通过（`release` → `8064f7e`）：Overview 集中度条的「Top 5」文字放到括号中间；Charts 页「As」菜单把选项不能用的原因整句显示，选项下方加一行说明各种图什么时候能用（PR #86–#89）。验证：`/api/ping` 返回 `8064f7e`、`/health` 200；在 production 前端确认说明文字、菜单里的完整原因和括号文字位置；k6 smoke p95 275.9 ms |
| `v1.7.0` | 2026-12-16 | 成功，一次通过（`release` → `29fa369`）：admin 页面放回顶部导航，头像菜单只留账号和 Log out；Import 页改名 Data management，登出时标题是 Log in；预览用 licence 字眼、默认列出全部执照可筛选；充电桩规格用数字填；深色模式底色亮一级；上传时可选 Merge（默认，保留文件里没有的执照）或 Replace（新增 `imports.merge` 栏，部署时自动迁移）（PR #91、#92）。验证：`/api/ping` 返回 `29fa369`、`/health` 200（迁移在启动时执行，服务正常起来）；production 前端的打包文件已含新文字；k6 smoke p95 271.3 ms |
| `v1.8.0` | 2026-12-17 | 成功，一次通过（`release` → `f17dead`）：Audit log 与 Users 页可分给其他 admin、main admin 不可改（PR #95）；Ask 可追问（#96）；Symfony / Guzzle 安全补丁（#97）；公开页面 Totals 开关，默认 Match ST's report（新 view `sites_as_reported`，部署时自动迁移）（#98）；换文件时清掉上传错误、旧修正列表框内滚动（#99）；没套用的旧修正可选择照样套用（#100）；Users 页说明文字占满宽度（#101）。验证：`/api/ping` 返回 `f17dead`、`/health` 200；production `view=st` 返回 `meta.view = st`，`POST /api/admin/imports/{id}/carried/apply` 未登录 401；k6 smoke p95 472.1 ms（刚部署后，接近 500 ms 门槛） |
| `v1.8.1` | 2026-12-18 | 成功，一次通过（`release` → `94bc5c2`）：Overview 数字卡两行、卡片和标题加图标、4pt 间距（PR #103）；Key findings 移到图表下、开关前改图标（#104）；统一页面标题横幅、入场动画、图标放大（#105）；动画放慢（#106）；数字卡变矮（#107）；按钮、圆角、hover 统一，下载按钮统一，Data Quality 标出待处理和已修复两组规则，背景加深，Ask 改成聊天，admin 页面用同样的标题（#109）；「Apply my fix anyway」按钮改成琥珀色淡底（#110）；开关改为 Original / Cleaned，Original 下 licences 按行数算，统计缓存加版本号（#111）；开关加「Data」字样和数据库图标（#112）。验证：`/api/ping` 返回 `94bc5c2`、`/health` 200；production `view=st` 时 sites = licences = 2,545（import #10），`view=cleaned` 时 2,527 / 2,509，breakdown 的 licences 合计 2,545；前端已是新版（含 Original data）；k6 smoke p95 285.4 ms |
| `v1.8.2` | 2026-12-22 | 成功，一次通过（`release` → `773cd66`）：每天早上 7 点检查 ST 网站有没有新的牌照数据，只比较不改数据，有变化时 Data management 页显示 Review changes，没有时可按 Check ST now，失败会发邮件（PR #115）；demo 脚本更新（#114）。production `/health` 200，`POST /api/ops/st-check` 已上线（无 token 回 401），三个 job 全过（tag 在 main 且 CI 通过、移动 `release`、production ping/health/前端/k6 smoke） |
| `v1.8.3` | 2026-12-22 | 成功，一次通过（`release` → `69fc7c7`）：按「Check ST now」后换页再回来，卡片仍显示「Checking ST…」（PR #118）；Future work 加入每个充电点对应几辆电动车、区级地图和马来文界面（#119）；league/commonmark 升到 2.11.1，修 GHSA-3jp3-hwvj-8g（#117）。production smoke p95 229.9 ms |
| `v1.8.4` | 2026-12-22 | 成功（`release` → `87269a9`）：Original data 也算 admin 排除的行（PR #120），migration 从保留的 Excel 补回 production 的 20 行（AC 42、DC 5），Original data 变成 2,565 行、6,224 units、7,486 bays，和 ST 网站一致；邮件改走 Resend 的 HTTPS API（#121）。「Production is live」第一次失败：新版本启动时 `/health` 回了 502（大概是 migration 补回那 20 行时），重跑这个 job 后通过，smoke p95 290.9 ms、错误率 0% |
| `v1.8.5` | 2026-12-23 | 成功（`release` → `ad187a4`）：Original data 用导出时的值（PR #123），migration 从保留的 Excel 读回 production 18 行 admin 修正前的值。上线后 Original data 2,565 行、AC 5,029、DC 1,195、7,486 bays、211.70 MW，和 ST 网站一致；Cleaned data 不变（AC 4,938、DC 1,193）。邮件改走 Resend HTTPS API 后，Ops 页「Email this report」在 production 收到。smoke p95 211.3 ms，错误率 0%。 |

## 还没做

- 暂无必须交付的项目；剩下的是 Future work 和 repo 公开后要开的设置

## 数据源核对（2026-12-15）

用户想直接从 ST 的 Looker Studio 报表（现称 Data Studio）读取数据，由 admin 比对后决定用哪一份。核对结果：

- **没有可用的 API**：报表只提供分享链接、组件链接和 iframe 嵌入；表格上没有 Export，"Show data request" 给的是 Google 内部才能打开的 `go/` 链接。自动抓取只能模仿浏览器调用未公开的内部接口，会随时失效，也可能违反使用条款，所以不做。比对和选择沿用现在的上传、预览比对、确认或丢弃、回滚流程。
- **我们的导出就是报表的完整数据**：`EVCS_Full_Data_Export.xlsx` 的 AC 4,946、DC 1,187、bay 7,389 / 5,004 / 2,385 与报表完全一致。
- **两边相差约 46 台不是数据错误**：导出里有 18 行除了序号（`BIL.`）以外完全一样（例如 `LA 12/1/16/2395`、`/2422`、`/2445`），由 `exact_duplicate` 规则去掉（sites = 去掉完全重复后的行），共 45 台 AC、1 台 DC。ST 的报表把这些行重复计入了。
- **2026-12-15 再查一次**：没有找到公开 API。data.gov.my 没有 ST 的 EVCS 数据集；PLANMalaysia 的 MEVnet 看板没有公开接口；政府正在开发的 e-Mobility Service Platform（eMSP）将来会用 API 接到 MEVnet，目前还没上线。所以继续用上传、比对、确认的流程，eMSP 上线后再评估。
- **清洗规则抽查（2026-12-15）**：每条规则在现有数据上各抽 3 行人工核对，结果都正确（例如「7/7/2026 - 6/7/2026」标为日期无效，「LA 12/1/16/1301(D-EVCS)」补上空格，「22.0kWac : 2 unit」但 AC 栏是 1 时标为 spec_unparsed）。所有行都有装机容量，没有 0 台的行。对账见决定表「和 ST 报表对账」。

## Future work

不在这次的交付范围内，之后再做：

- **按人口和面积的覆盖率、和国家目标的差距（DIKW）**：2026-12-16 用户决定放进 Future work（「重点发现」和「用 AI 问数据」已做）。做法：每州每 10 万人的充电台数（必要时再加每平方公里），人口用 DOSM 的州人口估计（OpenDOSM「Population Table: States」<https://open.dosm.gov.my/data-catalogue/population_state>，可下载；2025 年全国 3,420 万，2026 年估计已发布但数据页可能还没收录），面积和人口密度用同一份 DOSM 发布。国家目标是 Low Carbon Mobility Blueprint 2021–2030 的 10,000 个充电桩（9,000 AC + 1,000 DC），但年份有 2025 和 2030 两种说法（MITI 说会检讨，The Star 2024-10-30 写 2030），计的是充电桩而且包括沙巴、砂拉越，我们的数据是 ST 执照的台数、不含东马，所以只放一句有出处的说明，不算「完成百分比」。要先请用户确认人口年份和目标版本。
- **任选两次导入比较**：现在只能拿待确认的导入和当前公开的导入比较。之后可以在 Import history 里勾两次导入，用同一套比较（总数、各州、新增 / 移除 / 变更的执照）显示差别。用户 2026-12-16 决定之后再做。
- **每个充电点对应几辆电动车（按州）**：2026-12-22 用户放进 Future work（展示 slides 的 Next steps 也有）。和按人口的覆盖率一起做，回答「充电桩够不够用」：每州已登记的电动车数 ÷ 充电单元数。车辆数用 JPJ 在 data.gov.my 公开的车辆登记数据（有燃料类型）；实施前要确认能按州拆出纯电动车，以及年份和我们的导入日期对得上。东马同样不在 ST 数据里，只比半岛和纳闽。
- **区级地图和马来文界面**：2026-12-22 用户放进 Future work（slides 的 Next steps 也有）；两者在 proposal 里都是加分项。
  - 区级地图：数据有区（district）栏位，但拼写和行政区划要先清洗，才能对上马来西亚区级 GeoJSON 的边界；颜色和州级地图一样按充电单元数。
  - 马来文界面：所有页面英文 / 马来文切换（Nuxt i18n），文案、图表标签和导出的 CSV 列名都要翻译，数字和日期按 ms-MY 格式。要加 `@nuxtjs/i18n`，届时先问用户。

- **首屏 JS 再缩小**：ECharts 现在由全局 plugin 注册，所有页面（包括登录页）都会下载它。改成只在有图表的页面加载，LCP 预计可以从约 4 s 再降。另外可以在 CI 里加 axe 检查（要加 `@axe-core/playwright` 开发依赖），让无障碍问题在 PR 阶段就被发现。

- **CloudOps 看板显示 Sentry 错误数**：需要 Sentry 的 API token（只读）存在 Railway，由 API 定时或按需读取各项目最近 24 小时 / 7 天的错误数。目前错误要到 Sentry 网站看。
- **Charts 页保存图表、多个数字同图**：现在一次一个数字、一个分组，靠网址分享。保存需要存储和账号；多个数字同图要处理刻度不同（不用双 Y 轴，改用小倍数图或指数化）。
- **用户自己排版**：让访客拖动、调整每个卡片的位置和大小，并记住布局。需要拖放库（如 gridstack）、按屏幕宽度保存布局和额外的测试；公开看板的访客大多只看一次，价值不高。2026-12-11 决定不做。

- **压测规模回到 200 VU**：nightly 目前在 2 vCPU 的 runner 上用 80 / 120 VU。repo 公开后 runner 变为 4 vCPU，可以先在 Ops 页「Run a load test」试更高的人数，再改 nightly 的默认值；或者改用更大的 runner，或把 k6 放到另一台机器上，不和 API 抢 CPU。
- **nginx 微缓存**：在 API 镜像的 nginx 上缓存公开 GET 响应（如 60 秒），命中时不进 PHP。runner 上大概率能过 200 VU，线上也更抗压；代价是多一份 nginx 配置，导入后最多 60 秒仍是旧数据。目前线上流量用不到。

- **repo 改回 private 后的 CI 分钟与安全扫描**：2026-12-18 用户说展示后 repo 不会再公开，公司不打算付费。
  - **现况（2026-12-18 查组织账单）**：
    - 12 月 Actions 用了 2,280 分钟，原价 $13.69（$0.006/分钟），全部折抵，实付 $0；public repo 的标准 runner 免费、不限分钟。
    - private repo 每月含 2,000 分钟，超出按 $0.006/分钟收费。开 PR、push、merge 本身不收钱，收的是工作流跑掉的分钟。
  - **实测每次用量**（按 job 向上取整）：

    | 工作流 | 用量 |
    |---|---|
    | PR CI（E2E 约 6 分钟） | 约 14 分钟 |
    | merge 到 main | 约 3 分钟 |
    | Nightly：k6 load + spike | 8 分钟 |
    | Nightly：送运行摘要到 Ops 页 | 7 分钟（偏长，要查原因） |
    | Nightly：安全扫描 | 2 分钟 |
    | Nightly：健康检查 + k6 smoke | 1 分钟 |

    Nightly 一个月约 540 分钟。安全扫描（Trivy、Gitleaks、`composer audit`）每次只要 1–3 分钟，不是耗分钟的主因。Dependabot 不算 Actions 分钟，private 也免费。
  - **建议做法（按顺序）**：
    1. 安全扫描留在 GitHub Actions，不换工具。
    2. 省分钟：
       - nightly 的 k6 load / spike 改成每周一次或只手动跑；
       - 查清运行摘要 job 为什么要 7 分钟；
       - 只改文档的 PR 跳过 E2E。
    3. 在 GitHub 组织 billing 加付款方式并设每月上限（如 $10），超出时只付几块钱，不会被卡住。
    4. 另加本地 Gitleaks pre-commit hook，作为不花钱的额外一层。
  - **在自己电脑跑（self-hosted runner）**：
    - 在用户电脑上装 GitHub runner，设成 Windows 服务开机启动，Docker Desktop 也开机启动；需要的 job 把 `runs-on: ubuntu-latest` 改成 `self-hosted`。
    - 目前不算 GitHub 分钟（GitHub 2025-12 宣布对 private repo 的 self-hosted runner 收 $0.002/分钟，后来延后，届时要再确认）。
    - nightly 仍由 GitHub 定时触发（现为 UTC 18:00，即马来西亚时间凌晨 2 点）。电脑关机或睡眠时任务排队，最多 24 小时后取消，所以要让电脑那时不睡眠，或把时间改到电脑开着的时候。
    - 分法：
      - 健康检查和 k6 smoke 继续放 GitHub：它负责 production `/health`、让 Supabase 保持活跃、请 production 发每日报告，不能因电脑没开而停；
      - k6 load / spike 放用户电脑；
      - 安全扫描两边都可以。
  - **其他方案（评估过，暂不采用）**：
    - Google Cloud Build：每月 2,500 免费分钟，超出同为 $0.006/分钟，与 `infra/cloudrun/` 同在 Google Cloud，但要多维护一套 `cloudbuild.yaml`。
    - CircleCI 免费版：每月 30,000 credits，约 3,000–6,000 分钟。
    - Azure Pipelines：private 每月 1,800 分钟，需申请。
    - Bitbucket（50 分钟）和 AWS CodeBuild（约 100 分钟）都太少。
    - 外部扫描服务 Aikido、Semgrep 免费版（约 10 个 repo）可一个服务替代 Trivy + Gitleaks + `composer audit`，但要把源代码读取权限交给外部服务，需公司同意。
    - 换工具会改动 CLAUDE.md 定下的安全扫描组合，要另记决策。
    - 以上免费额度多来自第三方比较文章，实施前以官网价格页为准。
  - **时间**：12 月 22 日展示后、repo 改回 private 之前做；展示前不动 CI。
