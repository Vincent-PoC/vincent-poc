# EVCS Dashboard Proposal v4

2026-12-08 · 来源：[Claude Doc 原文](https://claude.ai/artifact/STKb61EUmtFWdpY7yMtiP4)（本文件是 repo 内的副本，供开发时参考）

## v4 改了什么

v3 的技术方向不变，主要问题是一个人两周做不完。v4 的改动：

- **范围分三档**：必须交付、简化交付、加分项；加分项只在必须交付完成后才做
- **产品故事收窄**：取消 Compliance / Market 双视角，Overview 只回答三个问题：充电桩在哪里、谁在建、快充够不够
- **认证简化**：Dashboard 公开访问，只有 Admin 上传需要登录；改用 Laravel Sanctum，不再对接 Supabase Auth
- **补上数据清洗规则**：每类脏数据写明处理方式和对 KPI 的影响
- **地图先做州级**：区级需要 GeoJSON 并对齐拼写，改为加分项
- **修正 Railway 额度**：试用期一次性 5 美元、30 天，之后每月 1 美元
- **排期加缓冲**：12-18 功能冻结，12-21 只修 bug、写文档、彩排

## 目标与范围

12 月 22 日交付一个已上线的 EVCS Licensee 总览 Dashboard：基于 2,531 条真实执照数据，使用公司技术栈 Nuxt 4 + Laravel 13，自带完整的自动化测试体系，并预留 CloudOps 安全监控能力。

- **交付形式**：1 人全职，11 个工作日（12-08 至 12-22，周末不排任务）
- **核心故事**：马来西亚 EV 充电基础设施的分布与运营商格局。看板回答三个问题：充电桩在哪里？谁在建？快充（DC）覆盖够不够？
- **核心策略**：少而精。先把必须交付做完、做稳，再逐项加上加分项
- **不可砍项**：自动化测试系统（unit / functional / UI / stress）和 CI/CD
- **MVP 成功标准**：公网可访问；CI 全绿；看板上每个数字都能追溯到清洗规则；评审通过一个链接就能看到全部测试报告

**范围分档**

| 档位 | 内容 |
| --- | --- |
| 必须交付 | Overview、Explorer、州级地图、Data Quality、Admin 上传；Excel 导入与清洗；四类自动化测试；CI/CD；Railway 部署 |
| 简化交付 | 安全扫描只用 Trivy、Gitleaks、Dependabot、`composer audit`；监控只用 `/health`、Sentry、UptimeRobot；只有一个 admin 账号 |
| 加分项 | 区级地图、每周 Ops & Security Digest、审计日志、PDF 导出、Semgrep / CodeQL、Laravel Pulse、州 × 运营商热力图、点位地图、多语言 |

## 数据现状

数据集共 2,531 行、15 列（马来文列名），无空值，来源为 Looker Studio 公开报告的导出。数据足够支撑看板，但有约 600 处质量问题，必须在入库前清洗。

列名：`BIL.`、`NO. LESEN`、`NAMA PEMEGANG LESEN`、`ALAMAT PEPASANGAN`、`NEGERI`、`DAERAH`、`KEUPAYAAN SETIAP UNIT PENGECAS`（多行规格文本，如 `360kW DC : 1 unit\n22kW AC : 2 unit`）、`JUMLAH BILANGAN UNIT PENGECAS`、`DC`、`AC`、`KAPASITI PEPASANGAN(kW)`、`TEMPOH SAH LESEN`（如 `28/10/2022 - 27/10/2032`）、`JUMLAH BAY`、`AC BAY`、`DC BAY`。

已验证成立：`JUMLAH BILANGAN UNIT PENGECAS = AC + DC`，`JUMLAH BAY = AC BAY + DC BAY`。

**原始规模（清洗前）**：充电桩 6,133 台（AC 4,946 / DC 1,187，DC 约 19%）· 装机约 209 MW · 车位 7,389 个 · 持牌人 326 家 · 覆盖 12 个州。执照开始日期覆盖 2022–2026 年。

**两个关键限制**

- 没有经纬度：地图只做州级色块图；区级需要马来西亚县级 GeoJSON 并对齐拼写变体，列为加分项；点位地图需要 geocode 约 2,480 个地址，也是加分项
- 不含 Sabah 和 Sarawak：这两个州的电力不归 ST 管辖，看板上需要明确标注

**数据清洗规则**

「数量」是 2026-11 导出文件实际导入后的结果（2026-12-09 实测），即每条规则影响的行数。

| 问题 | 数量 | 规则 | 对 KPI 的影响 |
| --- | --- | --- | --- |
| 执照号重复（同号对应不同公司或日期） | 50 行（去掉完全重复的行、统一执照号格式之后） | 全部保留，标记 `duplicate_licence` | 「站点数」按行计算；「执照数」按唯一执照号计算 |
| 完全重复的行（除 `BIL.` 序号外，所有列都相同） | 18 | 每组只保留第一行 | 删除的行不计入任何 KPI |
| 充电桩规格文本无法解析（如 `22kWac (3) & 60kWac (2)`、没写 AC/DC 的 `22.00 kW : 2 unit`） | 75 | 扩展解析规则后重试（支持 `-`、`=`、`X` 分隔，单行多项，以及「台数在前」的写法）；仍失败的标记 `spec_unparsed` | 台数用 AC、DC 列（完整无缺）；不进入功率分档 |
| 规格文本能解析，但台数和 AC、DC 列矛盾（如规格写 2 台 AC，列里是 2 台 DC） | 40 | 同样标记 `spec_unparsed`（2026-12-09 决定），在 Data Quality 页列出 | 不进入功率分档，所以分档的总台数和 KPI 一致 |
| 规格算出的 kW 与装机容量列不一致 | 25 | 以 `KAPASITI PEPASANGAN(kW)` 列为准，记录差值（0.1 kW 以内视为四舍五入） | 总装机 MW 只用容量列计算 |
| 有效期格式不统一（缺分隔符、两位年份） | 7 | 规则修正为 `dd/mm/yyyy - dd/mm/yyyy` | 修正后正常计入 |
| 日期异常（结束早于或等于开始，含开始年份 2035 的行；年份无法识别，如 `20236`） | 16 | 保留记录，日期置空，标记 `date_invalid`。期限不是 10 年（1 年、7 年各有几行）不算异常（2026-12-09 决定） | 计入总数，不进入新增趋势图 |
| 执照号格式变体（`D_EVCS`、`D-VCS`、`EVCS` 等后缀，号码和括号之间缺空格） | 27 | 统一为 `LA a/b/c/d (D-EVCS)`；其他格式（如 `ST(IP/JPE/L)…`）保持原样 | 修正后正常计入 |
| 公司名、区名拼写变体（`SDN. BHD.`、BATU FERRINGHI 三种写法） | 169（公司名 140，区名 29） | 公司名：只合并真的有多种写法的公司（15 家），统一为该公司最常用的写法；区名：别名映射表 | 运营商份额按合并后的名称计算 |

清洗后：站点 2,513 · 唯一执照 2,488 · 充电桩 6,087 台（AC 4,901 / DC 1,186）· 装机 208.26 MW · 持牌人 310 家。和「原始规模」的差额来自删除的 18 行完全重复数据，以及公司名的合并。

每条规则对应一个校验器和至少一个单元测试。每次导入都生成一份清洗报告，列出每条规则影响了多少行，并汇总成看板上的 **Data Health Score**：没有「未解决」问题的行占全部源数据行的比例。已修正的问题（`validity_format_fixed`、`licence_prefix_fixed`、`name_alias_applied`）不扣分；其余 5 类会扣分。2026-11 的数据得分为 92.5。评审问「209 MW 是怎么算的」时，可以直接指到这份报告。

## 产品设计：页面与 KPI

所有页面公开访问，不需要登录；只有 Admin 上传页需要管理员登录。v3 的 Compliance / Market 双视角已合并：执照均为 10 年期，未来 12 个月内到期的数量为 0，合规视角能讲的内容很少。所有 KPI 都来自数据集里真实存在的字段。

| 页面 | 内容 | 档位 |
| --- | --- | --- |
| Overview | 顶部 KPI：站点数、唯一执照数、充电桩台数、AC/DC 比、总装机 MW、持牌人数。「在哪里」：各州台数和 DC 占比；「谁在建」：运营商 Top 10 份额（按台数和 kW）；「快充够不够」：功率分档分布、各州 DC 台数；每月新增执照趋势 | 必须交付 |
| Explorer | 全量明细表，模糊搜索，按州、区、运营商、功率过滤，导出 CSV；每行显示清洗标记 | 必须交付 |
| Map | 州级色块地图（标注不含 Sabah、Sarawak），点击后下钻到 Explorer | 州级必须交付，区级为加分项 |
| Data Quality | Data Health Score、每条清洗规则影响的行数、异常记录列表 | 必须交付 |
| Admin | 管理员登录后上传 Excel 并导入，查看历次导入记录 | 必须交付 |

功率分档：AC ≤ 7.4 kW / 11 kW / 22 kW / 22 kW 以上；DC 50 kW 以下 / 50–89 kW / 90–180 kW / 180 kW 以上。共 8 档，覆盖数据中的每一个 kW 值（2026-12-09 决定：原方案的 6 档漏掉了约 360 台，其中 DC 低于 50 kW 的有 253 台）。分档只统计规格能解析的行（5,787 台）；`spec_unparsed` 行的 300 台单独列出，两者合计等于总台数 6,087。

每个页面都显示数据来源与「Data as of」日期。

## 技术栈

与公司现有技术栈保持一致：评审能直接看懂，以后同事也能接手维护。

| 层 | 选型 | 理由 |
| --- | --- | --- |
| Frontend | Nuxt 4 + Vue 3 + TypeScript，SPA 静态生成；Nuxt UI / Tailwind；ECharts（vue-echarts） | 公司栈；静态站点可免费托管在 CDN |
| Backend | Laravel 13 + PHP 8.4-FPM，容器镜像 `serversideup/php:8.4-fpm-nginx`；Scramble 自动生成 OpenAPI | 公司栈；Nginx 与 FPM 同在一个容器，适合各类云容器服务 |
| Database | Supabase Postgres（Laravel `pgsql` 驱动） | 关系型数据，SQL 聚合方便；免费层无需绑卡 |
| Auth | Laravel Sanctum；只有一个 admin 账号（由 seeder 创建，密码放在环境变量） | 数据公开，只有上传需要登录；不用跨服务验证 JWT，省 1–2 天 |
| Storage | Supabase Storage | 保存上传的原始 Excel，方便追溯；以后存放周报 |
| 数据导入 | `maatwebsite/excel` 分块读取（chunk reading）+ Artisan 命令 `evcs:import` + Admin 上传页；每次导入记录一个批次 | 分块读取把内存控制在 0.5 GB 以内；可重复导入，结果可追溯 |
| 数据校验 | Laravel Validator 规则 + `import_issues` 表 | 支撑 Data Health Score |

现有的 Selenium 爬虫依赖 Looker Studio 页面结构，不进入 MVP；之后可作为定时自动同步任务接入。

## 系统架构

所有服务都是容器，换云只需替换托管层。

```
User / Admin (browser)
        │
        ▼
Nuxt 4 SPA ──REST──▶ Laravel 13 API ──SQL──▶ Supabase
Cloudflare Pages     Railway · Docker        Postgres
Overview · Explorer  Import · Clean · REST   Storage (uploads)
· Map                        ▲
        ▲                    │ deploy image (GHCR)
        │ deploy static      │
        └──── GitHub Actions CI/CD ────┘
              Pest · Vitest · Playwright · k6 · Trivy
              Reports → GitHub Pages

Monitoring (UptimeRobot · Sentry) ──/health checks──▶ Laravel API
```

前端、API、数据库分别托管，彼此只通过 HTTPS 通信，管理员登录用 Sanctum token。合并到 `main` 后，Railway 和 Cloudflare Pages 通过各自的 GitHub 集成自动部署（Railway 等 CI 通过后才部署）。监控独立于应用运行。

## 自动化测试体系

测试是本项目不可砍的核心：每个 PR 必须全部通过才能合并。repo 暂时是 private，报告先以 GitHub Actions artifact 的形式保存；repo 公开后，再自动发布到一个公开的「测试报告中心」（GitHub Pages）。

| 类型 | 工具 | 覆盖重点 | 运行时机 |
| --- | --- | --- | --- |
| Unit | Pest（后端）、Vitest + `@nuxt/test-utils`（前端） | 每一条数据清洗规则、kW 规格解析、权限判断；覆盖率 ≥ 75% | 每个 PR |
| Functional / API | Pest Feature tests + CI 中真实 Postgres 容器；OpenAPI 契约校验（spectator） | 每个接口的状态码、返回结构、权限 | 每个 PR |
| UI / E2E | Playwright（headless，失败自动截图和录像） | 打开 Overview → 过滤州 → 地图下钻到 Explorer → 导出 CSV；管理员登录后上传 Excel | 每个 PR |
| Stress | k6：smoke / load（200 VU）/ spike；阈值 p95 < 500 ms、错误率 < 1% | 聚合接口与 Explorer 查询 | 每晚 + 发版前，压本地 docker-compose 环境 |
| 静态检查 | Larastan、Pint、ESLint、`vue-tsc` | 类型与代码风格 | 每个 PR |
| Security | Trivy、Gitleaks、Dependabot、`composer audit`（Semgrep、CodeQL 为加分项） | 镜像漏洞、密钥泄露、依赖、代码缺陷 | 每个 PR + 每晚 |

压测放在 CI 中针对本地容器运行，结果稳定可复现，也避免压垮线上免费实例；线上只跑轻量 smoke 测试。报告里会写明：这些数字反映的是 GitHub runner 上的本地容器性能，不代表线上免费实例的容量。

## CI/CD 流水线

流水线在第 2 天（12-09）就要打通到 staging，之后每天的功能都在一条已经跑通的流水线上叠加。CORS 和前后端跨域调用也在这一天打通。

1. `pr.yml`：lint 与静态检查 → unit → functional（Postgres service container）→ 构建镜像 → Trivy → docker-compose 启动 → Playwright → 报告上传为 artifact（repo 公开后发布到 GitHub Pages）
2. `main.yml`：合并后构建镜像并推送到 GHCR（SHA tag）。staging 由 Railway 和 Cloudflare Pages 的 GitHub 集成自动部署；Railway 部署成功后，`staging-smoke.yml` 对 staging 跑 smoke test
3. `release.yml`：打 `v*` tag → 人工批准（GitHub Environment）→ 部署 production
4. `nightly.yml`：k6 压测 + 安全扫描，结果发布到测试报告中心

repo 暂时保持 private，必要时再公开。免费组织的 private repo 不能使用 branch protection，所以公开前靠规范执行：不直接 push 到 `main`，必须通过 PR、CI 全绿才能合并。repo 公开后，`main` 开启 branch protection，强制执行这条规则。private repo 每月有 2,000 分钟 Actions 额度，workflow 要尽量精简。所有密钥都放在平台变量（Railway、Cloudflare）或 GitHub Secrets，不进仓库。

## CloudOps：Watchdog 与安全报告

MVP 只做最必要的监控：应用自检、外部巡检、异常告警和基础安全扫描。其余组件列为加分项，架构上已经留好位置，以后直接加上即可。

| 组件 | 工具 | 作用 | 档位 |
| --- | --- | --- | --- |
| 应用自检 | spatie/laravel-health | `/health` 端点；检查数据库连接和磁盘 | 必须交付 |
| 外部巡检 | UptimeRobot | 定时访问 `/health`；失败时发邮件告警 | 必须交付 |
| 异常告警 | Sentry（Laravel + Nuxt） | 实时捕获前后端异常 | 必须交付 |
| 安全扫描 | Trivy、Gitleaks、Dependabot、`composer audit` | 结果保留在 CI 日志和 artifact 中；repo 公开后改为以 SARIF 格式进入 GitHub Security 页面 | 必须交付 |
| 代码扫描 | Semgrep（PHP）、CodeQL（JS/TS） | 代码缺陷与安全问题 | 加分项 |
| 应用性能 | Laravel Pulse | 慢查询、请求延迟 | 加分项 |
| 审计日志 | `audit_logs` 表 | 记录登录、导入、管理操作 | 加分项 |

**每周 Ops & Security Digest（加分项）**：GitHub Actions 定时 workflow 每周汇总健康检查结果、Sentry 错误数、GitHub 安全告警（通过 GitHub API 拉取）和数据质量变化，先生成 Markdown 报告，时间充裕再做 PDF，存入 Supabase Storage。

**安全基线**：全站 HTTPS、CSP / HSTS 安全响应头、API rate limiting、CORS 白名单、最小权限。

## 部署方案：Railway（不用绑卡）

API 部署在 Railway，注册不需要信用卡，用 GitHub 账号验证即可。GCP、AWS、Azure 的普通账号注册都要绑卡，Azure for Students 又不支持马来西亚学生，所以先用 Railway；repo 里同时保留迁移到 Google Cloud Run 的配置。12-09 注册，30 天试用期覆盖到 1 月上旬，整个考核期都在试用期内。

| 部件 | 平台 | 说明 |
| --- | --- | --- |
| Laravel API（Docker） | Railway（试用期 → Free plan） | 试用期：一次性 5 美元额度，30 天有效；之后转为 Free plan，每月 1 美元额度。每个服务 1 vCPU / 0.5 GB 内存；开启闲置休眠，下次请求自动唤醒（[Railway 定价](https://docs.railway.com/pricing/plans)） |
| 镜像仓库 | GHCR | 免费；repo 公开前镜像也是 private |
| 部署 | Railway GitHub 集成 | 合并到 `main` 且 CI 通过后自动部署；不需要 `RAILWAY_TOKEN`。服务和 Supabase 都放在新加坡区域（跨区域时每次请求约 4 秒） |
| 定时任务 | GitHub Actions 定时 workflow | nightly 测试与扫描；（加分项）每周 Digest；不依赖 API 一直在线 |
| 外部巡检 | UptimeRobot 免费版 | 每 30 分钟检查一次 `/health`，避免服务一直醒着、耗尽免费额度 |
| Nuxt 前端（静态） | Cloudflare Pages | 免费、不用绑卡，自带全球 CDN |
| Database / Storage | Supabase 免费层 | 7 天无活动会暂停；nightly workflow 会访问数据库，保持活跃 |
| CI 与测试报告 | GitHub Actions（报告为 artifact） | private 期间每月 2,000 分钟；repo 公开后分钟数不受限制，报告改为发布到 GitHub Pages |

**迁移路径**：repo 里保留 Google Cloud Run 的 Terraform 配置和部署 workflow，默认不启用。拿到云账号后启用即可迁移，镜像和流水线都不用改。

**备用方案**：试用期结束后，每月 1 美元额度大概率不够服务长期在线。考核结束后如需长期保留，改用 Back4app Containers（不用绑卡，但只有 256 MB 内存），或升级 Railway Hobby（每月 5 美元）。

## 排期

| 日期 | 内容 |
| --- | --- |
| 12-08（二） | Profiling + 骨架 |
| 12-09（三） | CI + Staging 上线 |
| 12-10 – 12-11 | 导入 + 清洗规则 + API |
| 12-14 – 12-16 | 前端页面 + E2E |
| 12-17 | 压测 + 安全扫描 + 监控 |
| 12-18（五） | 功能冻结 + 发布 production |
| 12-19 – 12-20 | 周末缓冲 |
| 12-21（一） | 修 bug + 文档 + 彩排 |
| 12-22（二） | 考核演示 |

## 风险与对策

最大的风险是一个人的时间不够，所以提前定好砍范围的顺序。

| 风险 | 对策 |
| --- | --- |
| 开发进度落后 | 按「砍范围顺序」逐项砍，测试体系和 CI/CD 不砍 |
| 清洗规则比预期复杂 | 按错误数量优先处理；解析不了的记录标记为异常，不阻塞导入 |
| Railway 休眠导致演示时首次请求变慢 | 演示前 5 分钟预热；同时准备本地 docker-compose 作为备用 |
| Railway 免费额度用完 | 降低巡检频率；仍不够时切到 Back4app Containers，镜像和流水线不变 |
| 0.5 GB 内存导入 Excel 时内存不足（OOM） | 分块读取；部署后实测内存峰值；仍不够时改为在 CI 里用 Artisan 命令导入 |
| 评审标准未知，重点放错 | 尽早向公司确认评审更看重功能完整度、代码质量还是部署运维，再调整范围分档的边界 |

**进度落后时的砍范围顺序**（加分项本来就不做；必须交付里先砍第一项）：

1. Overview 的每月新增趋势图
2. Data Quality 页并入 Overview，改为一张卡片
3. Admin 上传页（保留 Artisan 命令导入）
4. k6 只保留 smoke 和 load，不做 spike

**加分项的顺序**（必须交付完成后才做）：区级地图 → 每周 Digest → 审计日志 → PDF 导出 → Semgrep / CodeQL → Laravel Pulse → 州 × 运营商热力图 → 点位地图 → 多语言 → Looker Studio 自动同步。

## Definition of Done

- [ ] production 环境公网可访问，Overview、Explorer、Map、Data Quality、Admin 五个页面全部可用
- [ ] CI 全绿，后端覆盖率 ≥ 75%
- [ ] Playwright 核心路径通过，k6 在本地容器上达到 p95 < 500 ms
- [ ] 无 Critical / High 级别漏洞
- [ ] 每条清洗规则都有单元测试，Data Health Score 与清洗报告一一对应
- [ ] 测试报告可以查看（repo 公开前用 Actions artifact，公开后用 GitHub Pages 的测试报告中心）
- [ ] README、架构图、runbook、部署与迁移说明齐全

## 已确认的决定

- 不使用 Render，API 部署到 Railway（不用绑卡），保留迁移到 Google Cloud Run 的配置
- GitHub repo 在 `Vincent-PoC` 组织下，暂时保持 private，必要时再公开；公开后开启 branch protection，测试报告发布到 GitHub Pages（2026-12-09 决定）
- 数据异常只在看板内标记和统计，不反馈给数据来源方
- 部署全部使用不用绑卡的免费服务
- Dashboard 公开访问，只有 Admin 上传需要登录（Laravel Sanctum）
- 范围分三档，加分项只在必须交付完成后才做

## 待确认

- 评审标准：更看重功能完整度、代码质量还是部署运维
- proposal 和项目文档是否需要英文版
