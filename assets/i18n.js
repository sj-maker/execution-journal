'use strict';
window.JournalI18n = (() => {
  const storageKey='execution-journal:language:v1';
  const normalize=value=>/^en(?:-|$)/i.test(String(value||''))?'en':'zh-CN';
  let language='zh-CN';try{language=normalize(localStorage.getItem(storageKey)||window.JournalPreferences?.read()?.language);}catch{}
  const catalog=new Map([
    ['执行力','Execution Journal'],['执行力首页','Execution Journal home'],['执行总览','Dashboard'],['交易计划','Session Plan'],['交易画廊','Trade Gallery'],['数据分析','Analytics'],['偏好设置','Preferences'],['模型库','Setup Library'],['工作台','Workspace'],['我的 Setup','My setups'],['仅本机访问','Local access only'],['我','Me'],['个人交易工作区','Personal trading workspace'],['更新于','Updated'],['以','Measured in'],['衡量执行',''],['读取评分模式中','Loading audit mode'],['纯本地评分模式','Local scoring mode'],['AI 视觉审单已开启','AI visual audit enabled'],['盈亏盲盒','P&L privacy'],['所有交易记录','All trading records'],['全部时间','All time'],['本周','This week'],['本月','This month'],['今年','This year'],['统计范围','Date range'],['导出 CSV','Export CSV'],['导入账单','Import statement'],['新建交易','New trade'],['＋ 新建交易','＋ New trade'],['重新连接','Reconnect'],['取消','Cancel'],['完成','Done'],['保存草稿','Save draft'],['锁定盘前计划','Lock pre-session plan'],['保存盘后复盘','Save post-session review'],['待复盘','Pending audit'],['已复盘','Audited'],['全部状态','All statuses'],['待复盘专区','Pending audit queue'],['待粘贴 TradingView 快照','TradingView snapshot needed'],['补充复盘 & 打分','Complete review & score'],['未启用 AI 视觉分析，已按本地 SOP 规则完成评分','AI vision is not enabled. Local SOP scoring is complete.']
  ]);
  for(const pair of [
    ['界面语言','Interface language'],['语言','Language'],['中文','中文'],['保存自己的交易模型，','Save your own trading models,'],['让每次审单都有明确依据。','and review every trade against clear criteria.'],['全站仅展示 R 倍数','Trading results are displayed in R only'],['关闭侧边导航','Close sidebar navigation'],['展开侧边导航','Open sidebar navigation'],['主导航','Main navigation'],['Execution Journal · 本地执行力复盘','Execution Journal · Local execution reviews'],['遵循模型，让过程可以重复。','Follow your model. Build a repeatable process.'],
    ['正在读取本地记录','Loading local records'],['正在读取本地记录…','Loading local records…'],['正在加载','Loading'],['正在加载你的交易…','Loading your trades…'],['交易记录','Trading records'],['本地图表存档、自评与执行报告。','Local chart archives, self-assessments and execution reports.'],['笔交易已归档','trades archived'],['▦ 全部','▦ All'],['全部','All'],['交易日期范围','Trade date range'],['搜索品种或笔记','Search symbols or notes'],['筛选交易情绪','Filter trading emotion'],['全部情绪','All emotions'],['冷静执行','Calm execution'],['FOMO 追单','FOMO chasing'],['报复性交易','Revenge trading'],['过早移保本','Early breakeven'],['无聊交易','Boredom trading'],['排序交易','Sort trades'],['最新优先','Newest first'],['最早优先','Oldest first'],['执行分最高','Highest execution score'],['已记录的交易','Recorded trades'],['截图保存在本机 · 点击卡片查看完整图表、自评和审计报告','Charts are stored locally · Open a card for its chart, self-assessment and audit.'],['范围内交易','Trades in range'],['笔已完成复盘','completed reviews'],['平均执行力','Average execution'],['正确执行，比单笔盈亏更重要','Consistent execution matters more than one outcome'],['累计结果','Cumulative result'],['最终 R 倍数累计','Cumulative final R'],['守规矩的交易','Compliant trades'],['执行分 ≥80','Execution score ≥80'],['历史演示记录','Historical demo record'],['模拟示意','Demo illustration'],['截图暂不可用','Chart unavailable'],['暂无图表','No chart'],['＋ 新建交易记录','＋ New trading record'],['没有符合筛选条件的交易。试试其他品种或情绪标签。','No trades match these filters. Try another symbol or emotion.'],['还没有交易记录。先在模型库保存 Setup，再新建第一笔复盘。','No trades yet. Save a setup in your library, then create your first review.'],['清除日期筛选','Clear date filter'],
    ['平均执行力得分','Average execution score'],['纪律，是唯一可控的优势','Discipline is the edge you can control'],['近 30 天','Last 30 days'],['次','times'],['亏损后 15 分钟冷静期','15-minute cooling-off period after a loss'],['先停下来，守住冷静期','Pause and respect the cooling-off period'],['按选定模型等待入场','Wait for your selected model’s entry'],['SOP / 违规胜率','SOP / Violation win rate'],['SOP 胜率','SOP win rate'],['违规胜率','Violation win rate'],['完美 SOP 保本率','Compliant SOP breakeven rate'],['执行力核心指标','Core execution metrics'],['执行力图表','Execution charts'],['纪律执行力累计曲线','Cumulative discipline curve'],['好执行会积累，即使这一笔没有盈利。','Good execution accumulates, even when a trade does not profit.'],['纪律积分','Discipline points'],['≥80 分：纪律向上','≥80 points: discipline builds'],['追单、报复：纪律回撤','Chasing or revenge: discipline declines'],['执行分布','Execution distribution'],['按执行力得分区间划分','Grouped by execution score'],['全部样本','All samples'],['笔交易','trades'],['执行力得分区间占比','Execution score distribution'],['执行质量与交易结果','Execution quality and trade outcomes'],['执行力得分区间 vs 平均 R 倍数','Execution score bands vs average R'],['全部记录','All records'],['不同执行力得分区间的平均 R 倍数','Average R by execution score band'],['用长期样本观察模型，避免被单笔盈亏牵着走。','Evaluate your model over a larger sample, without being driven by one outcome.'],['今日风控状态','Today’s risk status'],['执行洞察与交易日历','Execution insights and trading calendar'],['最近记录的交易','Recent trades'],['先看执行，再看结果。','Review execution before results.'],['打开交易画廊 ↗','Open Trade Gallery ↗'],['执行洞察','Execution insights'],['从本地记录中发现，需要坚持的下一件事。','Use local records to identify what to repeat next.'],['平均 R','Average R'],['每一笔交易的平均最终结果','Average final result per trade'],['盈利因子','Profit factor'],['盈利 R ÷ 亏损 R 绝对值','Winning R ÷ absolute losing R'],['守规矩交易','Compliant trades'],['最大 R 回撤','Maximum R drawdown'],['距离累计结果历史高点','Distance below the cumulative high'],['接受模型的正常成本。','Accept the normal cost of your model.'],['满分执行的 -1R 止损，仍然累积纪律积分。按所选模型的标准等待与执行。','A perfectly executed -1R stop still builds discipline. Wait and execute according to your selected model.'],['交易日历 · P&L calendar','Trading calendar'],['每日累计 R · 点击有记录的日期，打开对应的交易画廊','Daily cumulative R · Select a trading date to open its gallery.'],['上个月','Previous month'],['下个月','Next month'],['一','Mon'],['二','Tue'],['三','Wed'],['四','Thu'],['五','Fri'],['六','Sat'],['日','Sun'],
    ['🛑 风控红线熔断已触发 — 强制进入冷静期','🛑 Risk circuit breaker triggered — Enter a cooling-off period'],['🟡 今日盘前计划尚未锁定 · 点击前往设定今日 Bias 与风控红线','🟡 Today’s pre-session plan is not locked · Set your bias and risk limits'],['前往盘后复盘 ↗','Open post-session review ↗'],['查看今日计划 ↗','View today’s plan ↗'],['设定今日计划 ↗','Set today’s plan ↗'],['前往锁定计划 ↗','Open and lock the plan ↗'],['正在读取交易日期的盘前计划…','Loading the pre-session plan for this trade date…'],['计划状态暂未读取。保存时将由后端核实计划与风控规则。','Plan status is unavailable. The server will verify the plan and risk rules when saving.'],['当前方向与盘前 Bias 相反，保存将扣 10 分。','This direction opposes the planned bias. Saving deducts 10 points.'],['不顺应计划时请如实取消勾选。','Uncheck this if the trade did not follow the planned bias.'],['顺应盘前 HTF Bias','Aligned with planned HTF bias'],['无计划交易(-15分)','Unplanned trade (-15 pts)'],['逆势偏离Bias(-10分)','Against planned bias (-10 pts)'],['超限强行开单(-15分)','Trade beyond risk limit (-15 pts)'],
    ['补充截图与 Setup，完成执行力评分','Add a chart and setup to complete the execution audit'],['前往处理','Review now'],['尚未评分','Not scored yet'],['已自动关联盘前计划','Pre-session plan linked automatically'],['未匹配锁定计划','No locked plan matched'],['已保留导入时关联的盘前计划','The plan linked at import has been preserved'],['导入时未匹配锁定计划','No locked plan matched at import'],['导入时无计划违规扣分','No plan violation was recorded at import'],['完成复盘会保留已记录的计划扣分，不会重复扣除。','Completing the audit preserves recorded plan deductions without applying them twice.'],['账单基础数据保持不变','Imported order details remain unchanged'],['开仓','Opened'],['平仓','Closed'],['开仓价','Entry price'],['平仓价','Close price'],
    ['记录一笔真实的执行','Record your actual execution'],['先选你的 Setup，再提交图表。模型定义、截图与本次复盘会一同保存在本机。','Select your setup, then submit a chart. The model snapshot, chart and review are stored locally.'],['关闭录入窗口','Close trade entry'],['TradingView 链接','TradingView link'],['上传截图','Upload screenshot'],['TradingView 图表快照链接','TradingView snapshot link'],['支持 tradingview.com/x/… 与 s3.tradingview.com/snapshots/…png','Supports tradingview.com/x/… and s3.tradingview.com/snapshots/…png'],['交易图表截图','Trading chart screenshot'],['PNG、JPEG 或 WebP，最大 12 MB。请保留入场、止损与关键结构标记。','PNG, JPEG or WebP, up to 12 MB. Keep entry, stop and key structure markings visible.'],['本次评估模型','Model for this review'],['管理模型 ↗','Manage models ↗'],['选择已保存的 Setup，AI 只按该模型的标准审图。','Select a saved setup. AI uses only that model’s criteria.'],['还没有可用模型。','No active models yet.'],['先创建 S1、S2 或你自己的模型 ↗','Create S1, S2 or your own model first ↗'],['交易品种','Symbol'],['例如 NAS100','e.g. NAS100'],['交易方向','Direction'],['BUY · 做多','BUY · Long'],['SELL · 做空','SELL · Short'],['BUY · 多','BUY · Long'],['SELL · 空','SELL · Short'],['开仓时间','Open time'],['交易结果（R）','Trade result (R)'],['例如 -1 / 0 / 2.5','e.g. -1 / 0 / 2.5'],['入场时的真实情绪','Actual emotion at entry'],['模型自评','Model self-assessment'],['请按实际操作勾选','Check what you actually followed'],['请先选择模型','Select a model first'],['读取模型库中…','Loading setup library…'],['请选择本次评估的模型','Select the model for this review'],['请先在模型库创建 Setup','Create a setup in your library first'],['按下列模型标准逐项自评；AI 将结合图表逐项核查。','Assess each model criterion. AI will check each one against the chart.'],['个人复盘笔记','Personal review notes'],['当时看见了什么？是否按计划执行？下一笔要守住什么？','What did you see? Did you follow the plan? What must you protect on the next trade?'],['评分衡量执行过程，与这一笔盈亏无关。','The score measures execution, independently of this trade’s outcome.'],['归档截图并评分','Archive chart & score'],['归档截图并评分 ↗','Archive chart & score ↗'],['正在归档与评分…','Archiving chart and scoring…'],['交易详情','Trade details'],['关闭交易详情','Close trade details'],['本地图表存档','Local chart archive'],['TradingView 原链接 ↗','Original TradingView link ↗'],['打开高清本地截图','Open full-resolution local chart'],['此记录暂无可用截图','No chart is available for this record'],['新录入的 TradingView 快照将在归档后显示于此。','New snapshots appear here after archiving.'],['点击图片，在新窗口查看高清原图','Open the image in a new tab at full resolution'],['模拟演示图 · 非真实 TradingView 交易截图','Demo illustration · Not an actual trade snapshot'],['执行力得分','Execution score'],['交易结果','Trade result'],['Setup 核查报告','Setup audit report'],['本地规则','Local rules'],['纯本地规则','Local rules only'],['AI 视觉 + 本地规则','AI vision + local rules'],['本笔之前暂无亏损记录。守住模型，继续积累正确执行。','No earlier loss is recorded. Keep following your model.'],['历史模型记录','Historical model record'],['沿用历史评分','Historical scoring retained'],['此记录早于模型库。新交易请从模型库选择自己的 Setup。','This record predates the setup library. Select your own setup for new trades.'],['按保存的模型版本重新核查','Recheck against the saved model version'],['自报情绪','Self-reported emotion'],['已确认','Confirmed'],['图示不支持 · 评分已否决','Contradicted by chart · Criterion rejected'],['截图不足以判断','Insufficient chart evidence'],['记录这次执行中最需要记住的事情','Record what you most need to remember from this execution'],['笔记中的货币金额已隐藏，可改用 R 重写','Monetary amounts are hidden. You may rewrite the note in R.'],['以 R 重写笔记','Rewrite note in R'],['历史交易变更后，纪律曲线与全部统计将同步重算。','Changing a historical review recalculates discipline and statistics.'],['保存并重新评分','Save & rescore'],['正在保存并重新评分…','Saving and rescoring…'],
    ['先计划，再执行。','Plan first. Execute second.'],['记录今天的背景、关注位置与风险边界；盘前锁定后，用交易记录检验自己的执行。','Record today’s context, key levels and risk limits. Lock the plan, then review actual execution against it.'],['前一天','Previous day'],['后一天','Next day'],['今天','Today'],['计划日期','Plan date'],['正在读取…','Loading…'],['未创建计划','No plan created'],['草稿未锁定','Draft · Not locked'],['重新读取','Reload'],['盘前交易计划与风控设定','Pre-session plan & risk settings'],['明确本次交易时段的观察与限制。','Define your observations and limits for this session.'],['已锁定 · 仅查看','Locked · Read only'],['盘前计划内容','Pre-session plan'],['目标 Session','Target session'],['可多选','Select multiple'],['目标交易时段','Target trading sessions'],['新闻预警','News alert'],['无重大新闻','No major news'],['高影响数据','High-impact data'],['记录本次 Session 的新闻风险。','Record news risk for this session.'],['当前心态','Mental state'],['冷静专注','Calm and focused'],['正常','Normal'],['疲惫睡眠不足','Tired / Sleep deprived'],['急躁想回本','Impatient / Trying to recover losses'],['如实记录交易前的状态。','Record your actual state before trading.'],['疲惫或急于回本时，建议把风险降到 0.5R，或者今天停手。','If tired or chasing recovery, consider reducing risk to 0.5R or stopping for the day.'],['关注品种','Watchlist'],['HTF Bias · 高周期方向','HTF bias'],['Bullish · 看涨','Bullish'],['Bearish · 看跌','Bearish'],['Range · 震荡','Range'],['流动性目标与关注位置 *','Liquidity targets & key levels *'],['写下本次 Session 关注的位置和需要等待的证据。','Describe the levels to watch and evidence required for this session.'],['盘前图表链接','Pre-session chart link'],['保存用于说明盘前背景的 TradingView 快照。','Save a snapshot showing the pre-session context.'],['盘前图表 · 本地预览','Pre-session chart · Local preview'],['盘前 TradingView 图表快照','Pre-session TradingView snapshot'],['今天的风险边界','Today’s risk limits'],['以 R 衡量','Measured in R'],['每日最大亏损','Maximum daily loss'],['填写负数，例如 −2R。','Enter a negative value, for example −2R.'],['最多交易笔数','Maximum trades'],['笔','trades'],['提前写下今天的停止条件。','Set today’s stopping conditions in advance.'],['草稿可以修改；锁定前请确认所有计划内容。','Drafts remain editable. Check every field before locking.'],['当前修改尚未保存。','Your changes have not been saved.'],['盘前计划已锁定','Pre-session plan locked'],['盘前计划已锁定，保持原始内容供当天与历史复盘核对。','The plan is locked. Its original contents remain available for review.'],['盘后复盘与当日关联订单','Post-session review & daily trades'],['当天的全部交易，与锁定计划放在一起查看。','Review all trades for this date alongside its locked plan.'],['当日累计结果 / 亏损上限','Daily cumulative R / Loss limit'],['交易笔数 / 上限','Trade count / Limit'],['顺应 HTF Bias','Aligned with HTF bias'],['当天还没有交易记录。记录后会在这里显示执行情况。','No trades are recorded for this date. They appear here after saving.'],['在交易画廊中查看当天记录 ↗','Open this day in Trade Gallery ↗'],['盘后复盘','Post-session review'],['只评价是否执行了计划，盈亏保持为 R。','Review whether the plan was followed. Keep outcomes in R.'],['锁定后仍可填写','Editable after locking'],['盘后复盘内容','Post-session review details'],['今天是否遵守计划？','Did you follow the plan?'],['请选择','Select an option'],['完全按计划','Fully followed'],['部分偏离','Partially followed'],['完全脱离计划','Not followed'],['Session 执行力自评分','Session discipline self-score'],['盘后复盘笔记','Post-session notes'],['哪些等待做到了？哪里偏离了计划？下一次准备怎样调整？','Where did you wait correctly? Where did you deviate? What will change next time?'],['盘后复盘可单独保存和继续补充。','Save and update the post-session review independently.'],['当日执行边界','Daily execution limits'],['计划与记录，放在同一处核对。','Compare the plan and actual records in one place.'],['距离当日亏损上限','Remaining daily loss buffer'],['计划时段','Planned sessions'],['尚未选择','Not selected'],['高周期方向','Higher-timeframe bias'],['先完成盘前计划，再开始记录交易。','Complete your pre-session plan before recording trades.'],['风险边界为当前草稿，确认后再锁定。','These are draft limits. Confirm them before locking.'],['风险边界来自已锁定的盘前计划。','Risk limits come from the locked pre-session plan.'],['已触及计划边界，请停止新增交易并复盘。','A plan limit was reached. Stop opening trades and review the session.'],['计划先于评估','Planning precedes evaluation'],['把准备、执行与复盘分开。','Keep preparation, execution and review distinct.'],['写下盘前计划','Write the pre-session plan'],['先明确时段、背景和风险边界。','Define the session, context and risk limits first.'],['确认后锁定','Confirm, then lock'],['锁定后保持原计划，留下可核对的记录。','Keep the original plan locked as a reviewable record.'],['回看当天执行','Review the day’s execution'],['复盘可以继续补充，盘前内容保持不变。','Update the review while the pre-session plan stays unchanged.'],['前往盘后复盘 ↓','Go to post-session review ↓'],['Setup 的评估标准由','Setup evaluation criteria are managed in the'],['管理。这里记录本次 Session 的计划，不预设交易方法。','library. This page records your session plan without prescribing a trading method.'],['锁定这份盘前计划？','Lock this pre-session plan?'],['取消锁定','Cancel locking'],['锁定后，盘前计划将不能再修改。盘后复盘仍可以填写和保存。','After locking, the pre-session plan cannot be edited. Its post-session review remains editable.'],['继续修改','Keep editing'],['确认锁定','Confirm lock'],['草稿已保存','Draft saved'],['正在处理…','Processing…'],['盘前计划已锁定，盘前字段不可修改。','The pre-session plan is locked; its fields cannot be edited.'],['盘后复盘已保存。','Post-session review saved.'],['盘后复盘已保存','Post-session review saved'],['盘后复盘已保存，可以继续补充。','Post-session review saved. You can continue updating it.'],['复盘修改尚未保存。','Review changes have not been saved.'],['已关联计划','Plan linked'],['未关联锁定计划','No locked plan linked'],['顺应 Bias','Aligned with bias'],['暂无截图','No chart'],['本地图片暂不可用','Local image unavailable'],
    ['你的模型，由你定义。','Your model. Your criteria.'],['＋ 创建模型','＋ Create model'],['AI 配置与状态 ↗','AI configuration & status ↗'],['搜索模型名称或说明','Search model names or descriptions'],['筛选模型状态','Filter model status'],['可用模型','Active models'],['全部模型（含归档）','All models (including archived)'],['正在读取本地模型…','Loading local models…'],['已保存的交易模型','Saved trading models'],['正在读取模型库…','Loading setup library…'],['创建交易模型','Create trading model'],['关闭模型编辑器','Close model editor'],['模型名称','Model name'],['例如 S1、S2、Model 3','e.g. S1, S2 or Model 3'],['新模型','New model'],['保存后可在新建交易中选择','Available for new trades after saving'],['模型说明与审单指引','Model description & audit instructions'],['评估标准','Evaluation criteria'],['1–12 项，每项设置权重，合计必须为 100 分。','Define 1–12 weighted criteria totaling 100 points.'],['平均分配','Distribute evenly'],['＋ 添加标准','＋ Add criterion'],['权重合计','Total weight'],['每一项都来自你的模型定义。','Each criterion comes from your own model definition.'],['AI 会逐项给出证据','AI provides evidence for each criterion'],['模型版本会随每笔交易一同保存。','The model version is stored with each trade.'],['载入最新版本','Load latest version'],['保存模型','Save model'],['仅按权重评分','Score by weight only'],['未满足时同时判定 FOMO 追单','Also flag FOMO chasing when unmet'],['未满足时同时判定过早移保本','Also flag early breakeven when unmet'],['没有符合条件的模型','No matching models'],['先保存你的第一个 Setup','Save your first setup'],['调整搜索或状态筛选，或者创建新的模型。','Adjust search or filters, or create a new model.'],['从一个名称开始，例如 S1 或 Model 2，再添加你自己的评估标准。','Start with a name, then add your own review criteria.'],['可用','Active'],['已归档','Archived'],['尚未添加模型说明；按下方评估标准核查。','No model description yet. Use the criteria below.'],['编辑模型','Edit model'],['查看模型','View model'],['正在归档…','Archiving…'],['归档','Archive'],['保留模型和历史交易快照，停止用于新的交易','Preserve the model and historical snapshots; stop using it for new trades'],['查看已归档模型','View archived model'],['编辑交易模型','Edit trading model'],['保存新版本','Save new version'],['此模型已停止用于新交易，历史交易的模型快照仍然保留。','This model is no longer available for new trades. Historical snapshots remain preserved.'],['保存将产生新版本，已记录的交易仍使用原来的快照。','Saving creates a new version. Existing trades retain their original snapshots.'],['移除','Remove'],['标准名称 *','Criterion name *'],['写下这项模型需要满足的条件','Describe the condition this model must meet'],['权重（分） *','Weight (points) *'],['图表证据与判定方法','Chart evidence & assessment method'],['说明图上需要看见什么，以及什么情况代表不满足或无法判断。','Describe the required evidence, contradictions and conditions that prevent a judgment.'],['未满足时的行为诊断（可选）','Behavior flag when unmet (optional)'],['每项权重需要为 1–100 之间的整数。','Each weight must be an integer from 1 to 100.'],['所有标准的权重必须合计为 100 分。','All criterion weights must total 100 points.'],['正在保存…','Saving…'],['模型已保存，可在新建交易中选择。','Model saved. It is now available for new trades.'],
    ['工作区偏好','Workspace preferences'],['管理显示方式、AI 审单配置与模型库的使用方式。','Manage display settings, AI audits and the setup library.'],['当前浏览器设置','Current browser settings'],['个人工作区','Personal workspace'],['交易保存在本机','Trades are stored locally'],['每次执行都有依据','Every execution has a clear reference'],['外观','Appearance'],['暗色护眼主题','Dark theme'],['评分依据','Scoring basis'],['你的模型与行为规则','Your model and behavior rules'],['交易时区','Trading timezone'],['显示偏好','Display preferences'],['设置保存在当前浏览器，刷新页面后仍会保留。','Settings are saved in this browser and persist after reloading.'],['只用 R 衡量交易结果','Measure outcomes in R only'],['R ONLY · 始终开启','R ONLY · Always enabled'],['默认统计范围','Default date range'],['用于总览、画廊和数据分析。','Applies to Dashboard, Gallery and Analytics.'],['信息密度','Display density'],['调整卡片和表格留白。','Adjust spacing in cards and tables.'],['舒适','Comfortable'],['紧凑','Compact'],['恢复默认','Restore defaults'],['保存偏好','Save preferences'],['Setup 模型库','Setup library'],['自定义评估标准','Custom evaluation criteria'],['总分 100','100 points total'],['每笔交易保留模型版本','Each trade preserves its model version'],['历史可追溯','Historical traceability'],['AI 视觉审单','AI visual audit'],['已配置 Key · 待调用核验','Key configured · Verification pending'],['未配置 Key · 本地评分','No key configured · Local scoring'],['视觉模型','Vision model'],['自动降级','Automatic fallback'],['始终开启','Always enabled'],['如何开启或更换 AI 模型？','How do I enable or change the AI model?'],['在本机','In your local'],['中填写','set'],['，并按需修改支持图片输入的','and choose an image-capable'],['行为防火墙','Behavior firewall'],['共享行为规则','Shared behavior rules'],['模型标准权重合计','Total model criterion weight'],['亏损后冷静期','Cooling-off period after a loss'],['满分执行正常止损','A normal loss with perfect execution'],['仍是 100 分','Still 100 points'],['行为扣分怎样触发？','What triggers behavior deductions?'],['有未保存的修改','Unsaved changes'],['偏好已保存','Preferences saved'],['偏好已保存到当前浏览器。','Preferences saved in this browser.'],['默认值已恢复，保存后生效','Defaults restored. Save to apply.'],
    ['总览','Overview'],['交易表现','Performance'],['时间分析','Time analysis'],['风险分布','Risk distribution'],['回撤健康','Drawdown health'],['交易行为','Trading behavior'],['分析导航','Analytics navigation'],['按实际交易记录分析执行与结果。','Analyze execution and outcomes from actual records.'],['暂无符合范围的交易','No trades in this range'],['调整统计范围，或前往交易画廊录入第一笔交易。','Adjust the date range or record your first trade in the gallery.'],['当前范围暂无交易。','No trades in the current range.'],['累计 R','Cumulative R'],['SOP 交易','SOP trades'],['违规交易','Violation trades'],['胜率','Win rate'],['保本率','Breakeven rate'],['平均执行分','Average execution score'],['交易总数','Total trades'],['胜 / 负 / 保本','Wins / Losses / Breakeven'],['结果分布','Outcome distribution'],['净 R','Net R'],['期望值','Expectancy'],['平均盈利 R','Average winning R'],['平均亏损 R','Average losing R'],['平均每笔','Average per trade'],['交易日数','Trading days'],['活跃交易日','Active trading days'],['累计结果曲线','Cumulative result curve'],['交易结果分布','Trade outcome distribution'],['每日 R 分布','Daily R distribution'],['按最终 R 分组','Grouped by final R'],['交易频率','Trading frequency'],['时段','Session'],['小时','Hour'],['星期','Weekday'],['月份','Month'],['按开仓小时','By entry hour'],['按星期','By weekday'],['按品种','By symbol'],['品种','Symbol'],['方向','Direction'],['开仓 / 平仓时间','Open / Close time'],['笔数','Trade count'],['最高单笔 R','Best single-trade R'],['最低单笔 R','Worst single-trade R'],['中位数 R','Median R'],['标准差','Standard deviation'],['结果波动','Outcome variability'],['上侧分位','Upper percentile'],['下侧分位','Lower percentile'],['保本占比','Breakeven share'],['样本量','Sample size'],['先看样本，再解释统计','Review the sample before interpreting statistics'],['当前 R 回撤','Current R drawdown'],['距累计结果历史高点','Below the cumulative result high'],['按交易最终结果计算','Based on final trade outcomes'],['回撤阶段','Drawdown periods'],['包含未恢复阶段','Includes unrecovered periods'],['最长回撤','Longest drawdown'],['自然日；未恢复计至今日','Calendar days; open drawdowns run through today'],['水下曲线 · Underwater','Underwater curve'],['0R 表示处于历史高点；负数表示距离高点的 R 差值','0R marks the historical high. Negative values show the R gap below it.'],['开始日期','Start date'],['谷底日期','Trough date'],['恢复日期','Recovery date'],['深度','Depth'],['持续时间','Duration'],['尚未恢复','Not yet recovered'],['没有回撤','No drawdown'],['亏损后下一笔胜率','Next-trade win rate after a loss'],['盈利后下一笔胜率','Next-trade win rate after a win'],['冷静期违规','Cooling-off violations'],['15 分钟规则或自报 REVENGE','15-minute rule or self-reported revenge'],['追单次数','Chasing trades'],['模型关联的追单违规或自报 FOMO','Model-linked chasing or self-reported FOMO'],['距此前最近亏损单的间隔','Time since the most recent losing entry'],['按开仓时间差；不是亏损平仓到再次入场的时间差','Based on entry-time gaps, not the interval from a losing exit to re-entry'],['行为与结果','Behavior and outcomes'],['系统行为','System behavior'],['全部交易','All trades'],['心理诊断的边界','Limits of behavioral interpretation']
  ])catalog.set(...pair);
  for(const pair of [
    ['导入 cTrader / MT5 账单','Import cTrader / MT5 statement'],['关闭账单导入窗口','Close statement import'],['上传账单与设置 R 基准','Upload statement & set R baseline'],['先把已平仓订单换算为净 R，再进入待复盘队列补充图表与 Setup。','Convert closed trades into net R, then complete their charts and setup reviews in the pending queue.'],['选择 cTrader 或 MT5 账单文件','Choose a cTrader or MT5 statement file'],['拖拽账单到这里，或点击选择文件','Drop a statement here or click to select a file'],['CSV / HTML / HTM · 单份不超过 8 MB','CSV / HTML / HTM · Up to 8 MB per file'],['账单内容仅在本次预览中解析，不保存原文件。','The statement is parsed for this preview only. The original file is not archived.'],['当前账户 1R 基准金额','Current account 1R risk baseline'],['仅此换算基准保存在当前浏览器。订单金额不会入库。','Only this conversion baseline is saved in your browser. Order amounts are never stored in the database.'],['账单平台','Statement platform'],['自动识别','Auto-detect'],['报表时区','Report timezone'],['例如 Asia/Kuala_Lumpur','e.g. Asia/Kuala_Lumpur'],['与账单时间一致，用于匹配正确的计划日期。','Match the report timezone so trades link to the correct plan date.'],['解析并预览','Parse & preview'],['选择一份已平仓交易账单开始。','Select a closed-trade statement to begin.'],['入库前核对','Review before importing'],['全选可导入订单','Select all eligible orders'],['订单号','Order ID'],['计划匹配状态','Plan match'],['净 R 结果','Net R result'],['只展示净 R。可微调单笔结果；更改 1R 基准会重新计算全部 R，并覆盖手动调整。重复订单会自动禁用。','Only net R is shown. Adjust individual results if needed. Changing the 1R baseline recalculates all R values and replaces manual edits. Duplicate orders are disabled.'],['入库后状态：待复盘 · 尚未评分','Imported status: Pending audit · Not yet scored'],['订单已保存为待复盘；到交易画廊补充 TradingView 图表和模型自评。','Orders are pending audit. Complete their TradingView charts and model self-assessments in the gallery.'],['前往待复盘队列 ↗','Open pending audit queue ↗'],['Profit、Commission、Swap 等金额只用于本次 R 换算。确认导入时仅发送净 R 与订单资料，不将账单金额写入数据库。','Profit, commission and swap amounts are used only for this R conversion. Confirmation sends net R and order details; statement amounts are never written to the database.'],['导入不会自动认定 Setup 已通过。','Importing does not imply that a setup has passed.'],['确认导入选中订单','Import selected orders'],['正在解析…','Parsing…'],['正在导入…','Importing…'],['R 基准暂未保存到浏览器，仍可继续本次预览。','The R baseline could not be saved in this browser. You can continue with this preview.'],['本地服务未返回有效数据，请确认 PHP 与数据库正在运行。','The local service returned invalid data. Check that PHP and MySQL are running.'],['账单处理未完成，请稍后重试。','Statement processing did not complete. Please retry.'],['已导入 / 重复','Imported / Duplicate'],['已匹配当日计划','Daily plan matched'],['逆势偏离 Bias · −10 分','Against planned bias · −10 points'],['无锁定计划 · −15 分','No locked plan · −15 points'],['未发现重复订单','No duplicate orders found'],['请输入有效 R','Enter a valid R value'],['1R 基准必须为大于 0 的有效数字。','The 1R baseline must be a valid number greater than 0.'],['已按新的 1R 基准重算全部净 R，原手动调整已覆盖。','All net R values were recalculated using the new baseline. Previous manual edits were replaced.'],['请先选择一份 CSV 或 HTML 账单。','Select a CSV or HTML statement first.'],['请填写与报表一致的时区。','Enter the timezone used by the report.'],['正在读取账单、换算 R 并检查重复订单…','Reading the statement, converting R and checking duplicates…'],['账单预览格式不完整，请重新解析。','The statement preview is incomplete. Parse it again.'],['账单','Statement'],['解析提醒','Parsing notes'],['未找到可导入的已平仓订单。','No eligible closed trades were found.'],['解析已取消或超时，请重新选择账单。','Parsing was cancelled or timed out. Select the statement again.'],['解析未完成，没有订单写入数据库。','Parsing did not finish. No orders were written to the database.'],['请选择 CSV、HTML 或 HTM 格式的账单。','Select a CSV, HTML or HTM statement.'],['账单必须大于 0 字节且不超过 8 MB。','The statement must be larger than 0 bytes and no more than 8 MB.'],['请至少选择一笔未重复的订单。','Select at least one non-duplicate order.'],['请将选中订单的净 R 调整为 −999.99 至 +999.99 内的有效数字。','Selected orders must have valid net R values between −999.99 and +999.99.'],['账单已处理，原金额预览已清除。','Statement processed. The temporary monetary preview has been cleared.'],['打开待复盘队列，补充截图与模型自评。','Open the pending queue to add charts and model self-assessments.'],['导入完成，预览中的订单金额已清除。','Import complete. Temporary order amounts have been cleared.'],['保存等待超时。请先刷新画廊确认订单是否已入库；重复订单会被自动跳过。','Saving timed out. Refresh the gallery to check whether the orders were imported. Duplicates are automatically skipped.'],['请核对服务器返回结果，再决定是否重试。','Check the server result before retrying.'],['请一次拖入一份账单文件。','Drop one statement file at a time.'],
    ['服务器未返回有效数据。请确认 PHP 已启动，并已导入 setup.sql。','The server returned invalid data. Check that PHP is running and setup.sql has been imported.'],['无法连接本地服务器，请确认 PHP 与 MySQL 服务正在运行。','Cannot connect to the local server. Check that PHP and MySQL are running.'],['无法连接本地服务，请确认 PHP 与 MySQL 正在运行。','Cannot connect to the local service. Check that PHP and MySQL are running.'],['操作未完成，请稍后重试。','The operation did not complete. Please retry.'],['等待服务器超时。请刷新看板确认记录是否已保存，避免重复录入。','The request timed out. Refresh the dashboard to check whether the record was saved before retrying.'],['页面验证已失效，请刷新页面后重新提交。','Page verification expired. Reload the page before submitting again.'],['页面验证已失效，请刷新后重试。','Page verification expired. Reload and retry.'],['数据库连接或写入失败，请检查 config.php 并确认已导入 setup.sql。','Database connection or write failed. Check config.php and confirm setup.sql has been imported.'],['提交内容过长。','The submitted content is too large.'],['提交内容必须为有效的 JSON。','The request must contain valid JSON.'],['提交内容格式不正确。','The request format is invalid.'],['请选择有效的情绪标签。','Select a valid emotion tag.'],['请选择 TradingView 链接或截图上传。','Choose a TradingView link or screenshot upload.'],['请先创建并选择一个交易模型。','Create and select a trading model first.'],['截图最大支持 12 MB。','Screenshots can be up to 12 MB.'],['记录已保存；看板刷新失败，请点击重新连接。','The record was saved, but the dashboard did not refresh. Select Reconnect.'],['交易已归档，执行力评分已完成。','Trade archived and execution score completed.'],['复盘已保存，所有执行力统计已更新。','Review saved and execution statistics updated.'],['请先等待本地记录加载完成。','Wait for local records to finish loading first.'],['已导出当前范围的 R 倍数与执行记录。','R results and execution records for this range were exported.'],['浏览器无法保存本地偏好，请检查本地存储权限。','The browser could not save preferences. Check local storage permissions.'],['暂无交易数据','No trading data'],['无样本','No sample'],['Chart.js 暂不可用；本地统计数据照常更新。','Chart.js is unavailable. Local statistical data continues to update.'],
    ['保存 S1、S2、Model 3 等交易模型；每次审单先选择模型，再让 AI 按该版本的规则核查图表。','Save models such as S1, S2 or Model 3. Select a model for each review so AI checks the chart against that version.'],['这里保存的是你自己的 Setup 定义，没有预设交易策略。交易会保留所选模型的版本快照，之后编辑模型不会改写已有复盘。','Store your own setup definitions without a predefined strategy. Each trade preserves its model version; later edits do not rewrite past reviews.'],['用自己的话描述这个 Setup 的适用条件、触发顺序、入场要求和失效条件。AI 将结合下面的逐项标准核查。','Describe the setup context, trigger sequence, entry requirements and invalidation conditions. AI will check them alongside the criteria below.'],['确认、否定或无法判断。缺少图表标记时不会假装知道真实下单行为；API 不可用时仍可用你对此模型的自评完成本地评分。','Each criterion is confirmed, contradicted or unknown. Missing chart markers cannot prove actual order behavior. If the API is unavailable, your model self-assessment still supports local scoring.'],['全站与导出文件仅展示 R 倍数和执行得分，复盘文字中的货币金额始终遮盖。','The app and exports show only R and execution scores. Monetary values in review text remain masked.'],['用自己的名称和标准定义每一种 Setup，再在录入交易时选择。','Define each setup with your own name and criteria, then select it when reviewing a trade.'],['例如 S1、S2 或 Model 3。每个模型支持 1–12 项标准，权重合计为 100 分；系统不预设交易策略。','For example, S1, S2 or Model 3. Each model supports 1–12 criteria totaling 100 points. No trading strategy is predefined.'],['编辑或归档模型不会修改历史交易的评估口径。重新审单仍使用该笔交易保存的模型快照。','Editing or archiving a model does not change historical review criteria. Re-audits use the model snapshot saved with that trade.'],['AI 按所选 Setup 的说明、标准和自评核查截图。','AI checks the chart against the selected setup instructions, criteria and self-assessment.'],['API 配置状态不代表 Key 已通过验证；只有实际核查成功才采用 AI 结论。','A configured key is not yet a verified key. AI findings are used only after a successful audit.'],['Key 为空、超时或接口失败，仍归档有效截图，按所选模型的自评和本地行为规则评分并入库。','If the key is blank, the request times out or the API fails, valid charts are still archived and scored locally against the selected model and behavior rules.'],['。新交易或自定义模型交易重新审单时会自动尝试 AI。Key 不会显示在网页或导出文件中。','. New reviews and model-based re-audits automatically try AI. The key is never shown in the app or exports.'],['启用后会把本次截图、所选模型版本、自评和必要的交易上下文发送给 OpenAI；如希望这些内容留在本机，请将 Key 留空。无法从图上确认的标准会标为“无法判断”，不会凭空否定自评。','When enabled, the chart, selected model version, self-assessment and required context are sent to OpenAI. Leave the key blank to keep them local. Criteria without sufficient evidence remain unknown.'],['模型决定基础分，以下行为规则在各模型之间保持一致；显示偏好不改变评分。','The model determines the base score. Shared behavior rules apply across models; display preferences do not affect scoring.'],['距此前亏损单开仓不足 15 分钟，或主动标记报复性交易，扣 50 分。主动标记 FOMO，或未通过模型中映射为 FOMO 的标准，扣 40 分。主动标记过早移保本，或未通过对应映射标准，扣 15 分。','An entry within 15 minutes of the previous losing entry, or self-reported revenge, deducts 50 points. Self-reported or model-linked FOMO deducts 40. Early breakeven deducts 15.'],['每类行为最多扣一次，不同类别可叠加，最终分数限制在 0–100。普通未通过标准仅失去自己的权重；是否额外触发 FOMO 或过早保本，由你在模型库为该项设置。','Each behavior category is deducted once. Categories can combine; scores remain between 0 and 100. Ordinary unmet criteria lose only their own weight unless mapped to a behavior flag.'],['亏损后不足 15 分钟开仓会自动标记为报复性交易。报复 −50；自报追单或模型关联违规 −40；自报过早保本或模型关联违规 −15。每类仅扣一次，最低 0 分。','An entry within 15 minutes of a loss is flagged as revenge: −50. Self-reported or model-linked chasing: −40. Early breakeven: −15. Each category is deducted once; the minimum is 0.'],['正在归档图表并按所选模型核查；AI 不可用会自动完成本地评分。','Archiving and checking the chart against the selected model. Local scoring takes over if AI is unavailable.'],['正在归档图表并按所选模型完成本地评分。','Archiving and scoring the chart locally against the selected model.'],['统计以已记录的开仓时间及最终 R 值为准。R 曲线是累计交易结果，不代表账户百分比收益；未提供的数据不会被推算为真实值。','Statistics use recorded entry times and final R. The R curve is a cumulative result, not an account percentage return. Missing data is not fabricated.'],['你的交易，全局视角。执行质量与最终结果分开看。','Your trading in perspective. Review execution quality separately from final outcomes.'],['一笔按计划完成的止损，也是一笔值得记录的好交易。','A stop-loss executed according to plan is still a trade worth recording.'],['观察交易结果、胜负分布与期望值，保本单计入样本。','Explore outcomes, win/loss distribution and expectancy. Breakeven trades remain in the sample.'],['按开仓时间聚合，寻找执行更稳定的时间段。','Group by entry time to identify periods of more consistent execution.'],['理解单笔结果的分散程度与极端值。','Understand the spread and extremes of individual trade outcomes.'],['累计 R 距离历史高点有多远，又用了多久恢复。','See how far cumulative R is below its high and how long recovery takes.'],['观察亏损后的再入场、自报情绪和模型纪律。','Review re-entry after losses, self-reported emotions and model discipline.'],['当前少于 30 笔，极端分位值仅描述现有记录，不作风险预测。','Fewer than 30 trades are available. Extreme percentiles describe these records and are not risk forecasts.'],['分位数采用线性插值，只描述本范围历史样本。','Percentiles use linear interpolation and describe only the historical sample in this range.'],['行为标签来自你的自评、截图核查和指定冷静期规则。时间接近并不能证明真实心理；一笔交易可能同时计入多种行为。','Behavior tags come from self-assessments, chart checks and cooling-off rules. Short intervals cannot prove a trader’s mental state. A trade may count in several categories.'],['含货币金额的原文已遮盖并设为只读，保存时继续保留原文；请用 R 表达结果。','The original monetary text is masked and read-only. Saving preserves it; express outcomes in R.']
  ])catalog.set(...pair);
  for(const pair of [
    ['· 执行力','· Execution Journal'],['评估模型','Evaluation model'],['请启用 JavaScript 以使用交易录入、评分和看板功能。','Enable JavaScript to use trade entry, scoring and dashboard features.'],['图表来源','Chart source'],['该笔交易保存的 TradingView K 线截图','The saved TradingView chart for this trade'],['0 笔已选','0 orders selected'],['每笔 ≥80 分交易 +10；FOMO −40、报复性交易 −50，可叠加；其余违规按程度回撤。与盈亏金额无关。','Each trade scoring ≥80 adds 10 discipline points. FOMO deducts 40; revenge deducts 50. Categories can combine. Other violations reduce discipline by severity, independently of monetary outcomes.'],['以执行过程衡量每一笔交易。','Assess every trade by its execution process.'],['📋 待复盘专区','📋 Pending audit queue'],['待复盘 (','Pending audit ('],['复盘状态','Audit status']
  ])catalog.set(...pair);
  for(const pair of [
    ['金额已隐藏','Monetary amounts hidden'],['金额已显示','Monetary amounts visible'],['未记录','Not recorded'],['看板数据格式不完整，请检查服务端配置。','Dashboard data is incomplete. Check the server configuration.'],['尚未连接数据库。请按 README 配置 MySQL 并导入 setup.sql。','The database is not connected. Follow README to configure MySQL and import setup.sql.'],['数据库连接待就绪','Waiting for database connection'],['本地工作区 · 等待连接','Local workspace · Waiting for connection'],['已配置 AI；接口不可用时自动按本地 SOP 评分，下次录入会重新尝试 AI。每笔实际模式见审计列表。','AI is configured. If unavailable, local SOP scoring takes over and the next entry tries AI again. Each trade shows its actual audit mode.'],['全部评分由本机 SOP 规则完成，不发送截图至 OpenAI。','All scoring uses local SOP rules. Charts are not sent to OpenAI.'],['↗ BUY · 做多','↗ BUY · Long'],['↘ SELL · 做空','↘ SELL · Short'],['◈ AI + 本地','◈ AI + Local'],['◌ 本地规则','◌ Local rules'],['AI + 本地','AI + Local'],['保留原记录的自评标准与 25 分权重。','Original self-assessment criteria and 25-point weights are retained.'],['本次修改已保存，当前详情已更新；看板刷新失败，请关闭详情后点击“重新连接”，无需重复提交。','Changes were saved and these details are current. Close the dialog and select Reconnect to refresh the dashboard; do not resubmit.'],['复盘已保存；看板刷新失败，请重新连接。','Review saved. Reconnect to refresh the dashboard.'],['图表库暂不可用，以下统计仍由本地数据计算。','The chart library is unavailable. Statistics are still calculated from local records.'],['样本不足','Insufficient sample'],['范围内实际记录趋势','Trend of actual records in this range'],['起点','Start'],['% 执行','% execution'],['累计交易表现','Cumulative trading performance'],['累计 R 包含待复盘订单；执行分组仅包含已复盘订单','Cumulative R includes pending trades; execution groups include audited trades only'],['SOP ≥80分（R）','SOP ≥80 points (R)'],['违规交易（R）','Violation trades (R)'],['隐藏执行分组','Hide execution groups'],['对比执行分组','Compare execution groups'],['交易期望','Trade expectancy'],['每笔最终 R 的平均值','Average final R per trade'],['交易胜率','Trade win rate'],['胜 ·','wins ·'],['负 ·','losses ·'],['保本','breakeven'],['盈利 R 总和 ÷ 亏损 R 绝对总和','Total winning R ÷ absolute total losing R'],['月度结果','Monthly results'],['当前范围按开仓月份累计 R','Cumulative R by entry month in this range'],['品种表现','Symbol performance'],['比较范围内不同交易品种的累计 R','Compare cumulative R by symbol in this range'],['无亏损样本时不计算','Not calculated without losing trades'],['最终 R 的算术平均','Arithmetic mean of final R'],['单笔结果分布','Individual trade outcome distribution'],['纵轴为交易笔数；保本单独展示','Y-axis shows trade counts; breakeven is shown separately'],['−1R 至 < 0','−1R to < 0'],['> 0 至 1R','> 0 to 1R'],['> 1 至 2R','> 1 to 2R'],['累计 R 曲线','Cumulative R curve'],['按开仓顺序累计最终结果；不是盘中权益曲线','Final outcomes accumulated by entry order; not an intraday equity curve'],['距离高点（R）','Distance below high (R)'],['每月结果','Monthly results'],['交易笔数','Trade count'],['最佳开仓小时','Best entry hour'],['最差开仓小时','Worst entry hour'],['有交易记录的自然日','Calendar days with recorded trades'],['每活跃日交易','Trades per active day'],['按开仓日期统计','Grouped by entry date'],['按小时的累计 R','Cumulative R by entry hour'],['空时段没有交易，柱状图使用最终 R；以配置时区为准','Empty hours contain no trades. Bars show final R using the configured timezone.'],['按星期的累计 R','Cumulative R by weekday'],['周一到周日；无交易日不等于保本','Monday to Sunday; no trade does not mean breakeven'],['周一','Monday'],['周二','Tuesday'],['周三','Wednesday'],['周四','Thursday'],['周五','Friday'],['周六','Saturday'],['周日','Sunday'],['开仓小时明细','Entry-hour breakdown'],['最差单笔','Worst trade'],['本范围实际记录','Actual records in this range'],['最佳单笔','Best trade'],['样本标准差','Sample standard deviation'],['结果波动，非账户收益率','Outcome variability, not account return'],['结果中位数','Median outcome'],['按 R 值排序的中间位置','Middle outcome when sorted by R'],['按交易日累计；不包含没有开仓记录的日期','Grouped by trading day; dates without entries are excluded'],['分布与样本','Distribution and sample'],['指标','Metric'],['结果','Result'],['第 5 百分位','5th percentile'],['第 95 百分位','95th percentile'],['亏损交易占比','Losing-trade share'],['个交易日','trading days'],['天','days'],['本地服务未返回有效数据，请确认 PHP 和数据库正在运行。','The local service returned invalid data. Check PHP and MySQL.'],['请求超时，请重新读取确认结果，避免重复提交。','The request timed out. Reload to check the result before resubmitting.'],['读取失败','Loading failed'],['交易','Trade'],['当前修改尚未保存。切换日期会放弃这些修改，是否继续？','You have unsaved changes. Switching dates will discard them. Continue?'],['请至少选择一个目标 Session。','Select at least one target session.'],['请至少选择一个关注品种。','Select at least one watchlist symbol.'],['盘前草稿已保存。确认准备就绪后，再锁定计划。','Pre-session draft saved. Lock the plan when you are ready.'],['盘前计划已锁定，盘前内容不可再修改。盘后复盘可以继续填写。','The pre-session plan is locked and cannot be edited. Post-session reviews remain editable.'],['已保存到本机','Saved locally'],['等待有效的 TradingView 快照链接','Waiting for a valid TradingView snapshot link'],['准备读取原图…','Preparing to load the original chart…'],['正在下载本地预览…','Downloading the local preview…'],['预览未返回有效的本地图片。','The preview did not return a valid local image.'],['暂时无法预览','Preview unavailable'],['服务器未返回有效数据，请确认 PHP 和数据库正在运行。','The server returned invalid data. Check PHP and MySQL.'],['模型操作未完成，请稍后再试。','The model operation did not complete. Please retry.'],['读取或保存模型超时，请重新读取列表确认结果，避免重复创建。','Loading or saving timed out. Reload the list to check the result before creating another model.'],['模型库数据格式不正确，请检查服务端状态。','The model library data is invalid. Check the server.'],['模型库暂未就绪，点击“重新读取”重试。','The model library is unavailable. Select Reload to retry.'],['· 当前显示','· Showing'],['个','items'],['分','points'],['· 已归档','· Archived'],['上移','Move up'],['下移','Move down'],['模型已保存，列表刷新失败。点击“重新读取”即可，无需重复创建。','The model was saved, but the list did not refresh. Select Reload; do not create it again.'],['该模型已不存在，请关闭后重新读取列表。','This model no longer exists. Close the dialog and reload the list.'],['预览缺少有效的 R 换算数据，请重新解析账单。','The preview lacks valid R conversion data. Parse the statement again.']
  ])catalog.set(...pair);
  catalog.set('笔 ·','trades ·');
  for(const pair of [
    ['TradingView 图表链接','TradingView chart link'],
    ['支持公开图表 /chart/…、/x/ 快照与官方 PNG 原图','Supports published /chart/… ideas, /x/ snapshots and official PNG images'],
    ['等待有效的 TradingView 图表链接','Waiting for a valid TradingView chart link'],
    ['请输入有效的 TradingView 图表链接。','Enter a valid TradingView chart link.'],
    ['图表仅支持 HTTPS TradingView 链接。','Chart links must use HTTPS on TradingView.'],
    ['支持 TradingView 公开图表观点 /chart/品种/观点编号-标题/、/x/ 快照及官方 PNG。私人图表布局请使用快照或上传截图。','Supports published TradingView /chart/SYMBOL/ID-title/ ideas, /x/ snapshots and official PNGs. For private chart layouts, use a snapshot or upload a screenshot.'],
    ['页面未找到可下载的 TradingView 图表，请使用快照链接或上传截图。','No downloadable TradingView chart was found. Use a snapshot link or upload a screenshot.'],
    ['无法获取图表原图，请改用 TradingView 快照或上传截图。','The chart image could not be downloaded. Use a TradingView snapshot or upload a screenshot.']
  ])catalog.set(...pair);
  for(const pair of [
    ['日期','Date'],['模型','Model'],['证据时间线 ↓','Evidence timeline ↓'],
    ['交易证据时间线','Trade evidence timeline'],['阶段证据','Stage evidence'],['证据阶段','Evidence stage'],['证据对应时间','Evidence time'],['盘前计划','Pre-session plan'],['入场执行','Entry execution'],['止损管理','Stop management'],['离场结果','Exit outcome'],
    ['按阶段补齐决策证据。标注时间由你填写，截图不足以证明的先后顺序会保留为无法判断。','Add decision evidence by stage. Times are self-reported; any sequence the charts cannot establish remains unknown.'],
    ['按证据阶段筛选','Filter evidence by stage'],['重新读取证据','Reload evidence'],['＋ 添加阶段证据','＋ Add stage evidence'],['阶段图表截图','Stage chart screenshot'],['PNG、JPEG 或 WebP，最大 12 MB。','PNG, JPEG or WebP, up to 12 MB.'],
    ['当时的决定与依据','Decision and reasoning at the time'],['记录当时看见的结构、采取的操作，以及对应的模型标准。请使用 R 描述风险。','Record the visible structure, your action and the relevant model criterion. Describe risk in R.'],
    ['证据保存在本机，原交易和评分保持独立。','Evidence is saved locally, separately from the original trade score.'],['保存阶段证据','Save stage evidence'],['时间线联合核查','Combined timeline review'],['核查整条时间线','Review the full timeline'],
    ['按这笔交易保存的模型版本核查。未配置 AI 或接口失败时保留本地完整性检查；此报告不改写执行力得分。','Review against this trade’s saved model version. Without AI or if its API fails, a local completeness check is saved. This report does not change the execution score.'],
    ['证据操作未完成，请重试。','The evidence operation did not complete. Please retry.'],['正在保存证据…','Saving evidence…'],['处理中…','Processing…'],
    ['此阶段还没有截图。添加当时的图表与决策依据，补齐复盘证据。','No chart for this stage yet. Add the chart and reasoning from that decision.'],['原交易图表','Original trade chart'],['删除证据','Delete evidence'],
    ['证据或自评已更新，请重新核查时间线。','Evidence or self-assessment has changed. Review the timeline again.'],['AI 时间线核查','AI timeline review'],['本地证据完整性检查','Local evidence completeness check'],
    ['尚未核查。补齐证据后，可按保存的模型进行联合审阅。','Not reviewed yet. Add evidence, then review it against the saved model.'],['证据不支持','Not supported by evidence'],['正在读取阶段证据…','Loading stage evidence…'],['证据已更新。','Evidence updated.'],
    ['确认删除这张阶段证据？原交易截图与执行分不会改变。','Delete this stage evidence? The original chart and execution score will stay unchanged.'],
    ['原始交易截图，阶段与时间按开仓记录展示，无法单独证明实际操作先后。','Original trade chart. Its stage and time follow the entry record and cannot establish the actual sequence of actions.'],
    ['请选择有效的证据阶段。','Select a valid evidence stage.'],['证据发生时间无效，且不能晚于当前时间。','The evidence time is invalid or later than the current time.'],['请选择图表链接或截图上传。','Choose a chart link or screenshot upload.'],
    ['每笔交易最多保存 20 张补充证据，请先移除不需要的截图。','Each trade supports up to 20 additional charts. Remove unneeded evidence first.'],['交易证据已保存。','Trade evidence saved.'],['该证据不存在或不属于这笔交易。','This evidence does not exist or belongs to another trade.'],['交易证据已移除。','Trade evidence removed.'],
    ['请先添加至少一张交易证据截图。','Add at least one evidence chart first.'],['核查期间证据或自评已变更，请重新核查。','Evidence or self-assessment changed during review. Run the review again.'],['证据时间线核查已保存，原交易执行分保持不变。','Timeline review saved. The original execution score is unchanged.']
  ])catalog.set(...pair);
  // Weekly review labels and deterministic local report copy.
  for(const pair of [
  [
    "每周复盘",
    "Weekly Review"
  ],
  [
    "把一周的执行，变成下一周的行动。",
    "Turn this week’s execution into next week’s actions."
  ],
  [
    "根据真实交易、计划和模型记录生成复盘，找出反复出现的偏离。",
    "Review actual trades, plans and model records to identify recurring deviations."
  ],
  [
    "上一周",
    "Previous week"
  ],
  [
    "下一周",
    "Next week"
  ],
  [
    "选择周内日期",
    "Choose a date in the week"
  ],
  [
    "周一至周日 · 按开仓日期统计",
    "Monday–Sunday · Grouped by entry date"
  ],
  [
    "这一周还没有交易记录",
    "No trades recorded this week"
  ],
  [
    "有记录后自动生成统计。你仍然可以写下本周反思和下周行动。",
    "Statistics appear as trades are recorded. You can still write reflections and next week’s actions."
  ],
  [
    "前往交易画廊",
    "Open trade gallery"
  ],
  [
    "每周执行摘要",
    "Weekly execution summary"
  ],
  [
    "本周累计结果",
    "Weekly cumulative result"
  ],
  [
    "等待本周记录",
    "Waiting for this week’s records"
  ],
  [
    "平均执行力",
    "Average execution score"
  ],
  [
    "仅统计已复盘订单",
    "Audited trades only"
  ],
  [
    "交易与复盘进度",
    "Trades and review progress"
  ],
  [
    "笔已复盘",
    "audited trades"
  ],
  [
    "笔待复盘",
    "pending trades"
  ],
  [
    "高纪律交易占比",
    "High-discipline trade share"
  ],
  [
    "执行分 ≥80 · 以已复盘订单为基数",
    "Score ≥80 · Share of audited trades"
  ],
  [
    "每日结果与执行",
    "Daily results and execution"
  ],
  [
    "包含待复盘订单的 R，执行分只统计已复盘订单。",
    "R includes pending trades; execution scores include audited trades only."
  ],
  [
    "本周每日 R 与执行分图表",
    "Weekly daily R and execution chart"
  ],
  [
    "图表正在加载；下方表格可查看全部每日记录。",
    "Chart loading. The table below contains all daily records."
  ],
  [
    "每日数据",
    "Daily data"
  ],
  [
    "累计 R",
    "Cumulative R"
  ],
  [
    "本周自动复盘",
    "Automatic weekly review"
  ],
  [
    "根据本地记录归纳，随交易与复盘自动更新。",
    "Derived from local records and updated as trades are reviewed."
  ],
  [
    "本地生成",
    "Generated locally"
  ],
  [
    "下周建议聚焦",
    "Suggested focus for next week"
  ],
  [
    "填入下周重点",
    "Use as next week’s focus"
  ],
  [
    "已锁定盘前计划",
    "Locked pre-session plans"
  ],
  [
    "顺应计划方向",
    "Aligned with planned direction"
  ],
  [
    "胜 / 负 / 保本",
    "Wins / Losses / Breakeven"
  ],
  [
    "处理待复盘订单 ↗",
    "Review pending trades ↗"
  ],
  [
    "重复出现的行为",
    "Recurring behaviors"
  ],
  [
    "每笔交易在同一行为类别中只计一次。",
    "Each trade is counted once per behavior category."
  ],
  [
    "最常未完成的模型标准",
    "Most frequently unmet model criteria"
  ],
  [
    "按保存的模型版本核对",
    "Checked against the saved model version"
  ],
  [
    "模型与版本表现",
    "Performance by model and version"
  ],
  [
    "不同版本分别统计，保留当时的评估依据。",
    "Versions are grouped separately to preserve the original evaluation criteria."
  ],
  [
    "本周暂无模型交易样本",
    "No model trade samples this week"
  ],
  [
    "样本少时请谨慎解释表现；盈利结果不会代替执行评分。",
    "Interpret small samples cautiously. Profits do not replace execution scores."
  ],
  [
    "我的每周复盘",
    "My weekly reflection"
  ],
  [
    "保留自己的判断，为下周写下一项可执行的改变。",
    "Record your own assessment and one actionable change for next week."
  ],
  [
    "每周复盘内容",
    "Weekly reflection"
  ],
  [
    "这周做对了什么？",
    "What went well this week?"
  ],
  [
    "写下值得继续保持的等待、准备和执行。",
    "Record the patience, preparation and execution you want to repeat."
  ],
  [
    "这周学到了什么？",
    "What did you learn this week?"
  ],
  [
    "哪种偏离反复出现？当时的触发因素是什么？",
    "Which deviations recurred, and what triggered them?"
  ],
  [
    "下周只改善的一项行为",
    "One behavior to improve next week"
  ],
  [
    "选一个最需要改变的行为，保持具体。",
    "Choose one behavior to change and be specific."
  ],
  [
    "可检查的行动与停止条件",
    "Measurable actions and stop conditions"
  ],
  [
    "写清何时执行、如何检查，以及需要暂停的条件。",
    "Specify when to act, how to check it and when to pause."
  ],
  [
    "含货币金额的已有内容已遮盖并设为只读，保存时保留原文。",
    "Existing text containing currency amounts is masked and read-only. Saving preserves the original."
  ],
  [
    "结果与风险请使用 R 表达。复盘笔记只保存在本机。",
    "Express results and risk in R. Reflection notes stay on this computer."
  ],
  [
    "选择一周，开始整理。",
    "Choose a week to begin."
  ],
  [
    "保存每周复盘",
    "Save weekly reflection"
  ],
  [
    "较上一周",
    "Compared with last week"
  ],
  [
    "上一周无交易，暂无对比基准",
    "No trades last week; no comparison baseline"
  ],
  [
    "个百分点",
    "percentage points"
  ],
  [
    "本周暂无行为样本",
    "No behavior samples this week"
  ],
  [
    "已复盘样本中暂无未完成标准",
    "No unmet criteria in the audited samples"
  ],
  [
    "每日累计 R",
    "Daily cumulative R"
  ],
  [
    "每周复盘数据格式不正确，请重新读取。",
    "The weekly review data is invalid. Reload to retry."
  ],
  [
    "已保存，可继续补充",
    "Saved; you can keep editing"
  ],
  [
    "尚未保存本周复盘",
    "This week’s reflection has not been saved"
  ],
  [
    "结果与风险请使用 R 表达。",
    "Express results and risk in R."
  ],
  [
    "当前每周复盘尚未保存，切换周会放弃修改，是否继续？",
    "Your weekly reflection is unsaved. Switching weeks will discard changes. Continue?"
  ],
  [
    "用自动建议替换当前的下周重点？",
    "Replace your current focus with the automatic suggestion?"
  ],
  [
    "每周复盘已保存。",
    "Weekly reflection saved."
  ],
  [
    "交易记录已更新，保存笔记后可重新读取统计。",
    "Trade records changed. Save your notes, then reload the statistics."
  ],
  [
    "未选择模型",
    "No model selected"
  ],
  [
    "历史模型",
    "Historical model"
  ],
  [
    "未分配模型版本",
    "No model version assigned"
  ],
  [
    "历史版本",
    "Historical version"
  ],
  [
    "提前移保本",
    "Early breakeven move"
  ],
  [
    "无计划交易",
    "Unplanned trade"
  ],
  [
    "逆势偏离 Bias",
    "Against the planned bias"
  ],
  [
    "超限强行开单",
    "Entry beyond risk limits"
  ],
  [
    "所有结果按开仓日期归入本周，包含待复盘订单；平均执行分仅统计已复盘订单。",
    "Results are grouped by entry date and include pending trades; average execution scores include audited trades only."
  ],
  [
    "本周暂无交易记录",
    "No trades recorded this week"
  ],
  [
    "选择有交易记录的周，或先记录本周的观察与下周目标。",
    "Choose a week with trades, or record this week’s observations and next week’s goals."
  ],
  [
    "下周先锁定盘前计划，并为每个关键决策保留截图。",
    "Lock the pre-session plan first next week and keep screenshots of key decisions."
  ],
  [
    "待复盘订单尚不能代表执行质量，请补齐模型自评和截图。",
    "Pending trades do not yet indicate execution quality. Complete their model checks and screenshots."
  ],
  [
    "本周存在高执行分的正常亏损，复盘重点应放在过程而非单笔结果。",
    "Some normal losses had high execution scores. Review the process rather than the outcome of one trade."
  ],
  [
    "下周亏损后先完成冷静期与复盘，再决定是否继续记录新交易。",
    "After a loss next week, complete the cooling-off period and review before deciding whether to record another trade."
  ],
  [
    "下周入场前先核对自己的模型条件，缺少条件时记录观察而不是追单。",
    "Check your model conditions before entering next week. Record an observation when conditions are missing."
  ],
  [
    "下周调整止损前先核对模型条件，并保存调整前后的证据。",
    "Check your model conditions before adjusting stops next week, and keep evidence before and after each adjustment."
  ],
  [
    "下周每个交易日前先锁定计划，再记录新交易。",
    "Lock each day’s plan next week before recording new trades."
  ],
  [
    "下周入场前核对已锁定的方向，偏离时先写清原因。",
    "Check the locked directional bias before entering next week. Write down the reason for any deviation."
  ],
  [
    "下周触及笔数或亏损红线后，转入盘后复盘。",
    "Switch to post-session review when the trade count or loss limit is reached next week."
  ],
  [
    "相同行为在本周重复出现，优先选择一项行为建立具体检查步骤。",
    "The same behavior recurred this week. Choose one behavior and define a specific check for it."
  ],
  [
    "模型标准统计使用每笔交易保存的版本，标准漏项包含自评未勾选和 AI 明确否决。",
    "Criterion statistics use each trade’s saved model version. Unmet items include unchecked self-assessments and explicit AI failures."
  ],
  [
    "先补齐待复盘订单",
    "Complete pending reviews first"
  ],
  [
    "优先处理重复违规",
    "Address recurring violations first"
  ],
  [
    "保持可重复的执行过程",
    "Keep the execution process repeatable"
  ],
  [
    "先补齐本周待复盘订单的截图与 SOP，再确定下周的一项改进行为。",
    "Complete screenshots and SOP reviews for this week’s pending trades, then choose one behavior to improve next week."
  ],
  [
    "下周只选择一项最常漏掉的模型标准，入场前逐条核对并留存证据。",
    "Choose one frequently missed model criterion next week, check it before entry and retain evidence."
  ],
  [
    "下周继续按已锁定的计划执行，并保留入场、管理和离场证据。",
    "Continue following locked plans next week and retain entry, management and exit evidence."
  ]
])catalog.set(...pair);
  // Post-trade self-report labels; user text keeps its original language.
  catalog.set('交易后感受 ↓','Post-trade feelings ↓');
  catalog.set('选填','Optional');
  for(const pair of [
  [
    "交易后心理状态",
    "Post-trade mental state"
  ],
  [
    "离场后的主要感受",
    "Main feeling after exit"
  ],
  [
    "交易后的感受与下一步",
    "Post-trade feelings and next step"
  ],
  [
    "交易后感受笔记",
    "Post-trade reflection notes"
  ],
  [
    "平静接受",
    "Calm acceptance"
  ],
  [
    "释然放松",
    "Relieved"
  ],
  [
    "懊恼不甘",
    "Frustrated"
  ],
  [
    "后悔操作",
    "Regret about the decision"
  ],
  [
    "兴奋想继续",
    "Excited to keep trading"
  ],
  [
    "焦虑不安",
    "Anxious"
  ],
  [
    "疲惫",
    "Tired"
  ],
  [
    "记录离场后的真实感受，帮助下次开仓前复盘。此处不影响执行评分。",
    "Record your actual feelings after exit to review before your next entry. These notes do not affect execution scoring."
  ],
  [
    "例如：保本离场后有些不甘，先离开屏幕，等下一次符合模型的机会。",
    "For example: I felt frustrated after breakeven. I stepped away and waited for the next setup that met my model."
  ],
  [
    "笔记中的货币金额已隐藏，保存时保留原文。",
    "Currency amounts in these notes are hidden. Saving preserves the original text."
  ],
  [
    "以 R 重写感受",
    "Rewrite feelings in R"
  ],
  [
    "独立保存，不会重新调用 AI 或改变 R 结果。",
    "Saved independently, without calling AI again or changing the R result."
  ],
  [
    "保存交易后感受",
    "Save post-trade feelings"
  ],
  [
    "正在保存感受…",
    "Saving feelings…"
  ],
  [
    "有未保存的感受",
    "Unsaved feelings"
  ],
  [
    "感受已保存",
    "Feelings saved"
  ],
  [
    "交易后感受未保存，请重试。",
    "Post-trade feelings were not saved. Please retry."
  ],
  [
    "交易后感受返回记录不一致，请重新读取。",
    "The returned post-trade record does not match. Reload the trade."
  ],
  [
    "交易后感受笔记",
    "Post-trade feeling notes"
  ],
  [
    "交易后感受已保存，执行力得分保持不变。",
    "Post-trade feelings saved. The execution score is unchanged."
  ],
  [
    "请选择有效的交易后心理状态。",
    "Select a valid post-trade mental state."
  ],
  [
    "交易后感受笔记需要为有效文本，最多 4000 字。",
    "Post-trade notes must be valid text, up to 4,000 characters."
  ],
  [
    "请填写交易后心理状态或感受笔记。",
    "Enter a post-trade mental state or feeling notes."
  ],
  [
    "交易后感受已保存，请刷新列表。",
    "Post-trade feelings saved. Refresh the list."
  ]
])catalog.set(...pair);
  const patterns=[
    [/^(\d+) 胜 · (\d+) 负 · (\d+) 保本$/,m=>`${m[1]} wins · ${m[2]} losses · ${m[3]} breakeven`],
    [/^(执行总览|交易画廊|数据分析|偏好设置|模型库|交易计划|每周复盘)\s*·\s*执行力$/,m=>`${catalog.get(m[1])} · Execution Journal`],
    [/^(\d+(?:\.\d+)?) 分$/,m=>`${m[1]} pts`],[/^([−-]\d+) 分$/,m=>`${m[1]} pts`],[/^(\d+) 分钟$/,m=>`${m[1]} minutes`],[/^(\d+) 天$/,m=>`${m[1]} days`],[/^(\d+) 笔$/,m=>`${m[1]} trades`],[/^(\d+) 笔交易$/,m=>`${m[1]} trades`],[/^(\d+) 笔样本$/,m=>`${m[1]} trades`],
    [/^(\d+) 笔交易 · (\d+) 个交易日$/,m=>`${m[1]} trades · ${m[2]} trading days`],[/^样本 (.+) 笔$/,m=>`Sample: ${m[1]} trades`],[/^(\d+(?:\.\d+)?)% 执行$/,m=>`${m[1]}% execution`],[/^执行分 ≥\s*(\d+)$/,m=>`Execution score ≥${m[1]}`],[/^≥\s*(\d+) 分$/,m=>`≥ ${m[1]} points`],[/^(\d+)–(\d+) 分$/,m=>`${m[1]}–${m[2]} points`],
    [/^共 (\d+) 笔交易(?: · 当前显示 (\d+) 笔)?(?: · (最新优先|最早优先|执行分最高))?$/,m=>`${m[1]} trades${m[2]?` · Showing ${m[2]}`:''}${m[3]?` · ${catalog.get(m[3])}`:''}`],
    [/^📋 共有 (\d+) 笔导入订单待补充截图与 SOP 复盘 · 前往处理$/,m=>`📋 ${m[1]} imported trades need charts and SOP reviews · Review now`],[/^待复盘\s*[（(](\d+)[）)]$/,m=>`Pending audit (${m[1]})`],
    [/^开 (.+)$/,m=>`Open ${m[1]}`],[/^平 (.+)$/,m=>`Close ${m[1]}`],[/^开仓 (.+) · 平仓 (.+)$/,m=>`Opened ${m[1]} · Closed ${m[2]}`],[/^开仓价 (.+) · 平仓价 (.+) · 账单基础数据保持不变$/,m=>`Entry ${m[1]} · Close ${m[2]} · Imported order details remain unchanged`],
    [/^(\d{4}-\d{2}-\d{2}) 计划已锁定 · HTF Bias: (Bullish|Bearish|Range)$/,m=>`${m[1]} plan locked · HTF bias: ${m[2]}`],[/^关注品种: (.*?) · 流动性目标: ([\s\S]*)$/,m=>`Watchlist: ${m[1]} · Liquidity targets: ${m[2]}`],
    [/^⚠️ (\d{4}-\d{2}-\d{2}) 尚未锁定盘前交易计划！无计划开单将自动扣除 15 分执行力惩罚分$/,m=>`⚠️ No locked pre-session plan for ${m[1]}. An unplanned entry deducts 15 execution points.`],
    [/^⚠️ (\d{4}-\d{2}-\d{2}) 已有 (\d+)\/(\d+) 笔，累计 (.*?) \/ 红线 (.*?)。已触及风控限制，继续录入将额外扣 15 分。$/,m=>`⚠️ ${m[1]}: ${m[2]}/${m[3]} trades; total ${m[4]} / loss limit ${m[5]}. Another entry beyond these limits deducts 15 extra points.`],
    [/^🟢 今日交易计划已锁定 · HTF Bias: (.*?) · 今日开单额度: (\d+)\/(\d+) 笔 · 亏损缓冲剩余: (.*?)R$/,m=>`🟢 Today’s plan is locked · HTF bias: ${m[1]} · Trades: ${m[2]}/${m[3]} · Remaining loss buffer: ${m[4]}R`],
    [/^(今日|当日|所选日期)累计结果 (.*?)R，已触及盘前设定的 (.*?)R 单日止损底线$/,m=>`${m[1]==='今日'?'Today’s':'The selected day’s'} total ${m[2]}R has reached the daily loss limit of ${m[3]}R`],[/^(今日|当日|所选日期)开单已达 (\d+)\/(\d+) 笔上限$/,m=>`${m[1]==='今日'?'Today’s':'The selected day’s'} trade count has reached ${m[2]}/${m[3]}`],[/^(今日|当日)最近连续 2 笔交易的执行力均低于 60 分$/,m=>`The latest 2 trades ${m[1]==='今日'?'today':'on this date'} both scored below 60`],[/^(今日|当日)最近连续 2 笔交易出现 FOMO \/ 报复性交易标记$/,m=>`The latest 2 trades ${m[1]==='今日'?'today':'on this date'} have FOMO / revenge flags`],
    [/^盘前已锁定\s*([\d:]+)?$/,m=>`Pre-session plan locked${m[1]?` · ${m[1]}`:''}`],[/^保存于 ([\d:]+)$/,m=>`Saved at ${m[1]}`],[/^复盘保存于 ([\d:]+)$/,m=>`Review saved at ${m[1]}`],[/^计划违规 −(\d+) 分$/,m=>`Plan violation −${m[1]} points`],
    [/^版本 (\d+)( · 已归档)?$/,m=>`Version ${m[1]}${m[2]?' · Archived':''}`],[/^版本 (\d+) · 已保存快照$/,m=>`Version ${m[1]} · Saved snapshot`],[/^(.+?) · v(\d+) · 权重合计 100 分$/,m=>`${m[1]} · v${m[2]} · Total weight 100 points`],
    [/^(\d+) 个可用模型 · (\d+) 个已归档(?: · 当前显示 (\d+) 个)?$/,m=>`${m[1]} active models · ${m[2]} archived${m[3]?` · Showing ${m[3]}`:''}`],[/^另外 (\d+) 项标准$/,m=>`${m[1]} more criteria`],[/^(\d+) 项标准 · (\d+) 分$/,m=>`${m[1]} criteria · ${m[2]} points`],[/^标准 (\d+)$/,m=>`Criterion ${m[1]}`],[/^(上移|下移|移除)标准 (\d+)$/,m=>`${{上移:'Move up',下移:'Move down',移除:'Remove'}[m[1]]} criterion ${m[2]}`],[/^归档模型 (.+)$/,m=>`Archive model ${m[1]}`],
    [/^(\d+) 项标准，权重合计正确。$/,m=>`${m[1]} criteria; weights total 100 points.`],[/^还需分配 (\d+) 分。$/,m=>`Assign ${m[1]} more points.`],[/^请减少 (\d+) 分，合计必须为 100。$/,m=>`Remove ${m[1]} points; the total must be 100.`],[/^“(.+)”已归档，历史复盘保留。$/,m=>`“${m[1]}” archived. Historical reviews are preserved.`],
    [/^选择订单 (.+)$/,m=>`Select order ${m[1]}`],[/^订单 (.+) 净 R 结果$/,m=>`Order ${m[1]} net R result`],[/^(\d+) \/ (\d+) 笔可导入订单已选$/,m=>`${m[1]} / ${m[2]} eligible orders selected`],[/^(\d+) 笔重复订单已禁用$/,m=>`${m[1]} duplicate orders disabled`],[/^已解析 (\d+) 笔已平仓订单，请核对 R 与计划匹配。$/,m=>`${m[1]} closed trades parsed. Check their R results and plan matches.`],[/^成功导入 (\d+) 笔待复盘订单(?:，跳过 (\d+) 笔重复订单)?。$/,m=>`Imported ${m[1]} pending trades${m[2]?`; skipped ${m[2]} duplicates`:''}.`],
    [/^距上一笔亏损 (\d+) 分钟。本笔盈亏不参与执行力评分。$/,m=>`${m[1]} minutes since the previous losing entry. This outcome does not determine the execution score.`],[/^↯ 距上一笔亏损仅 (\d+) 分钟，触发 15 分钟冷静期防火墙，自动扣 50 分。$/,m=>`↯ Only ${m[1]} minutes since the previous losing entry. The cooling-off rule deducts 50 points.`],[/^系统判定：(.+)$/,m=>`System flag: ${core(m[1])}`],[/^历史检查项 (\d+)$/,m=>`Historical criterion ${m[1]}`],[/^盘前门禁 −(\d+) 分 · (.+)（保存时留痕，重新评分不重复扣分）$/,m=>`Pre-session gate −${m[1]} points · ${m[2].split('；').map(core).join('; ')} (recorded at save; not deducted twice)`],
    [/^查看 (.+?) (\d{4}-\d{2}-\d{2} [\d:]+) 的交易复盘$/,m=>`Review ${m[1]} at ${m[2]}`],[/^(.+?) 本地图表$/,m=>`${m[1]} local chart`],[/^(.+?) 图表截图$/,m=>`${m[1]} chart snapshot`],[/^平均 (.+?)R · (\d+) 笔$/,m=>`Average ${m[1]}R · ${m[2]} trades`],[/^累计纪律积分：(.*)$/,m=>`Cumulative discipline points: ${m[1]}`],[/^累计 R：(.*)$/,m=>`Cumulative R: ${m[1]}`],[/^(\d{4}-\d{2}-\d{2}) (\d+)笔 (.+)$/,m=>`${m[1]} · ${m[2]} trades · ${m[3]}`],[/^(\d+) 笔；前一笔按完整时间线判断$/,m=>`${m[1]} trades; previous trade follows the full timeline`],[/^(\d+) 笔 · (\d+) 个交易日$/,m=>`${m[1]} trades · ${m[2]} trading days`],[/^([\d+–<]+) 分$/,m=>`${m[1]} min`]
  ];
  for(const pair of [["保本与离场", "Breakeven & exits"], ["心理与下一笔", "Mental state & next trade"], ["交叉分析", "Cross analysis"], ["统一分析筛选", "Analysis filters"], ["开始日期", "From date"], ["结束日期", "To date"], ["账户", "Account"], ["全部账户", "All accounts"], ["全部品种", "All symbols"], ["全部方向", "All directions"], ["模型与版本", "Model & version"], ["全部模型版本", "All model versions"], ["最低执行分", "Minimum score"], ["最高执行分", "Maximum score"], ["计划关联", "Plan link"], ["全部计划状态", "All plan states"], ["已关联锁定计划", "Linked to locked plan"], ["未关联计划", "No plan linked"], ["全部感受", "All feelings"], ["审计状态", "Audit status"], ["应用筛选", "Apply filters"], ["清空筛选", "Reset filters"], ["筛选预设名称", "Filter preset name"], ["保存预设", "Save preset"], ["读取筛选预设", "Load filter preset"], ["删除预设", "Delete preset"], ["R 包含待复盘订单；执行分仅统计已复盘订单。日期条件与顶部统计范围同时生效。", "R includes pending trades; scores include audited trades only. Date filters intersect with the top date range."], ["开始日期不能晚于结束日期。", "The start date must not follow the end date."], ["最低执行分不能高于最高执行分。", "The minimum score must not exceed the maximum."], ["最多保存 30 个筛选预设。", "Up to 30 filter presets can be saved."], ["浏览器无法保存预设。", "Your browser could not save this preset."], ["暂无有效样本", "No valid samples"], ["历史模型", "Historical model"], ["保本交易", "Breakeven trades"], ["最终结果为 0R", "Final result equals 0R"], ["平均最大有利波动", "Average MFE"], ["仅使用已填写且口径一致的 MFE", "Recorded MFE with consistent units only"], ["盈利兑现率", "Profit capture"], ["仅统计盈利且 MFE 大于 0 的有效样本", "Winning trades with valid positive MFE only"], ["未补录离场数据", "Missing exit records"], ["缺失数据不按 0 计算", "Missing data is not counted as zero"], ["离场原因对比", "Exit reason comparison"], ["离场原因", "Exit reason"], ["保本止损", "Breakeven stop"], ["正常止损", "Stop loss"], ["目标止盈", "Take profit"], ["主动离场", "Manual exit"], ["其他原因", "Other reason"], ["离场过程明细", "Exit records"], ["交易", "Trade"], ["计划 R", "Planned R"], ["峰值至离场 R 差", "Peak-to-exit R gap"], ["持仓分钟", "Holding minutes"], ["有效相邻样本", "Valid adjacent pairs"], ["先平仓，再开下一笔；按账户配对", "Closed before next entry; matched within an account"], ["已记录感受", "Recorded feelings"], ["完整历史中的感受记录", "Feelings in the full trading history"], ["感受记录缺少平仓时间", "Feelings without close time"], ["不推测平仓到下一笔的间隔", "No inferred close-to-entry interval"], ["心理与下一笔行为", "Mental state & next-trade behaviour"], ["上一笔后感受", "Previous post-trade feeling"], ["配对样本", "Matched samples"], ["已复盘下一笔", "Audited next trades"], ["平均等待分钟", "Average wait (minutes)"], ["下一笔平均执行分", "Next-trade average score"], ["下一笔违规率", "Next-trade violation rate"], ["下一笔平均 R", "Next-trade average R"], ["配对溯源", "Pair provenance"], ["感受来源交易", "Source trade"], ["下一笔交易", "Next trade"], ["感受", "Feeling"], ["间隔分钟", "Gap (minutes)"], ["下一笔执行分", "Next-trade score"], ["模型与方向交叉分析", "Model × direction"], ["模型 / 版本 × 方向", "Model / version × direction"], ["保本次数", "Breakeven count"], ["品种与方向交叉分析", "Symbol × direction"], ["品种 × 方向", "Symbol × direction"], ["保本与离场记录", "Breakeven & exit record"], ["实际平仓时间", "Actual close time"], ["账单导入的时间保持只读。", "Imported broker timestamps are read-only."], ["原计划目标（R）", "Original target (R)"], ["最大有利波动 MFE（R）", "Maximum favourable excursion (R)"], ["最大不利波动 MAE（R）", "Maximum adverse excursion (R)"], ["填写正数幅度，例如 0.5R。", "Enter a positive magnitude, e.g. 0.5R."], ["未记录时留空", "Leave blank if not recorded"], ["独立保存，不调用 AI，不修改入场模型。", "Saved independently, without an AI call or model changes."], ["保存离场记录", "Save exit record"], ["补录实际平仓时间和过程数据。MFE / MAE 为你的记录，不由截图自动推断；这些字段不改变最终 R 或执行分。", "Record actual close time and excursions. MFE / MAE are your annotations, not screenshot estimates. These fields do not change final R or execution score."], ["券商导入", "Broker import"], ["MT5 / cTrader 独立导入模块", "Independent MT5 / cTrader import"], ["文件导入", "File import"], ["手动填写交易日志是主要录入方式。此模块用于补录券商已平仓订单；导入后进入待复盘，不替代你的模型、自评和笔记。", "Manual journaling remains the main workflow. Import closed broker trades here, then complete your own model checks and notes in the pending queue."], ["01 · 从终端导出", "01 · Export from terminal"], ["已平仓账单", "Closed-trade statement"], ["支持 MT5 HTML / CSV 与 cTrader CSV。选择正确的报表时区。", "Supports MT5 HTML / CSV and cTrader CSV. Select the correct statement timezone."], ["02 · 核对净 R", "02 · Check net R"], ["预览后确认", "Preview & confirm"], ["上传、换算和去重均需由你确认。原始账单与具体金额不写入数据库。", "Review conversion and duplicate checks before confirming. Original reports and currency amounts are not stored in the database."], ["03 · 手写复盘", "03 · Write your review"], ["补充自己的判断", "Add your own assessment"], ["到待复盘队列补充截图、模型清单、交易后感受与离场记录。", "Complete screenshots, model checks, post-trade feelings and exit records in the pending queue."], ["选择账单并预览", "Choose statement & preview"], ["手动填写交易", "Write a trade manually"], ["当前提供账单文件导入，尚未连接 MT5 终端实时同步。系统不会索取交易密码或自动下单，也不会在后台修改手工记录。", "Statement file import is available. Live MT5 terminal sync is not connected. No trading password is requested, no orders are placed, and manual records are not changed in the background."], ["比较保本、离场原因与已记录的过程数据。", "Compare breakeven, exit reasons and recorded excursions."], ["观察上一笔感受与下一笔执行的关联。", "Observe relationships between post-trade feelings and the next execution."], ["按模型版本、品种与方向交叉比较。", "Compare model versions, symbols and directions."], ["MFE / MAE 为用户补录，不代表自动行情计算。净 R 与浮动 R 应使用一致口径；这些统计是描述，不证明某种离场方式更优。", "MFE / MAE are user annotations, not automatic market calculations. Use consistent units for net and floating R. These statistics do not prove that an exit method is better."], ["部分 MFE 小于最终正 R，已从兑现率和回吐均值中排除，请核对口径。", "Some MFE values are below final positive R. They are excluded from capture and giveback averages; check their units."], ["此处观察上一笔交易后感受与下一笔行为的关联，不推断因果。感受可能事后填写；未证明当时已记录。筛选作用于下一笔，来源交易从完整账户历史查找。少于 20 对样本只作观察。", "These are associations, not causes. Feelings may have been recorded retrospectively. Filters apply to the next trade; source trades come from full account history. Fewer than 20 pairs are exploratory."], ["按保存的模型版本分组，执行分只统计已复盘交易。每组同时显示样本与保本次数。", "Grouped by saved model version. Execution scores include audited trades only. Sample and breakeven counts are shown for every group."]])catalog.set(...pair);
  for(const pair of [["MT5 自动同步", "MT5 automatic sync"], ["读取状态中", "Loading status"], ["先在本机 MT5 登录账户，再检测、预览或启用后台同步。手写日志继续保留，自动导入订单进入待复盘。", "Log in to the local MT5 terminal, then check, preview or enable background sync. Imported trades enter pending audit; manual journaling remains available."], ["本机 MT5 终端", "Local MT5 terminal"], ["账户号", "Account ID"], ["服务器", "Server"], ["检测后显示", "Shown after connection check"], ["1R 基准（账户币种）", "1R baseline (account currency)"], ["首次同步开始日期", "Initial sync start date"], ["连接币种", "Account currency"], ["1R 基准与账户币种一致。", "The 1R baseline uses your account currency."], ["检测已登录账户", "Check logged-in account"], ["预览已平仓订单", "Preview closed trades"], ["开启后台自动同步", "Enable background sync"], ["停止后台同步", "Stop background sync"], ["刷新状态", "Refresh status"], ["尚未检测连接。", "Connection not checked yet."], ["同步前核对", "Review before sync"], ["净 R", "Net R"], ["状态", "Status"], ["确认同步预览订单", "Confirm previewed trades"], ["后台每分钟检查一次，关闭网页后继续运行。电脑需保持开机、Windows 用户已登录，MT5 和 MySQL 可用。休眠、关机或退出 Windows 后暂停，恢复后补查历史。修改账户或 1R 基准后需重新开启后台任务。", "Background sync runs every minute, independently of this page. Keep the PC on and Windows signed in, with MT5 and MySQL available. It pauses during sleep, shutdown or Windows sign-out and catches up afterward. Re-enable the task after changing account or risk settings."], ["同步未完成，请重试。", "Sync did not complete. Please retry."], ["同步请求超时，请刷新状态后重试。", "Sync timed out. Refresh the status before retrying."], ["后台同步需检查", "Background sync needs attention"], ["后台任务等待检查", "Waiting for background check"], ["后台自动同步已开启", "Background sync enabled"], ["后台自动同步未开启", "Background sync off"], ["最近检查", "Last check"], ["最近成功", "Last success"], ["本次新增", "Added this cycle"], ["累计新增", "Total added"], ["已检测账户，请核对账户号、服务器及 1R 基准。", "Account detected. Check the ID, server and 1R baseline."], ["可能已有手写记录", "Possible manual record"], ["已导入，跳过", "Already imported; skipped"], ["待导入", "Ready to import"], ["预览已就绪，确认后进入待复盘。", "Preview ready. Confirm to add these trades to pending audit."], ["所选范围内没有新的已平仓订单。", "No new closed trades in this date range."], ["同步完成", "Sync complete"], ["新增", "Added"], ["跳过", "Skipped"], ["请点击检测，确认当前登录账户。", "Check the connection to confirm the logged-in account."], ["后台同步已开启，每分钟检查一次，关闭网页后继续运行。", "Background sync enabled. It runs every minute even after this page closes."], ["后台同步已停止。", "Background sync stopped."], ["后台检查完成", "Background check complete"], ["无法连接本地数据库，请保持 MySQL 运行。", "Cannot reach the local database. Keep MySQL running."], ["MT5 当前账户与已确认账户不同，本次未同步。", "The current MT5 account differs from the confirmed account. Nothing was synced."], ["发现可能已手写记录的订单，已跳过自动导入，请人工核对", "Possible manually recorded trades were skipped. Please reconcile them."], ["已有订单的 R 与终端结果不同，已保留原日志，请人工核对", "An existing R result differs from MT5. Your journal is preserved; please reconcile it."], ["仍有未平仓仓位，已跳过", "Open positions were skipped"], ["反手仓位暂不支持，已跳过", "Reversed positions are unsupported and were skipped"], ["缺少完整开仓成交，已跳过", "Positions missing complete opening deals were skipped"], ["仓位尚未完整平仓，已跳过", "Partially open positions were skipped"], ["平仓时间不在所选日期范围内，已跳过", "Closes outside the selected range were skipped"], ["存在无法归属仓位的账户调整，未计入单笔 R", "Unallocated account adjustments were excluded from individual trade R"], ["仓位成交数据不完整或不一致，已跳过", "Incomplete or inconsistent position history was skipped"], ["无法连接 MT5，请确认终端已登录并连接服务器。", "Cannot connect to MT5. Check terminal login and server connection."], ["没有找到所选 MT5 终端程序。", "The selected MT5 executable was not found."], ["连接到了不同的 MT5 终端，已停止读取。", "A different MT5 terminal was connected. Reading stopped."], ["MT5 登录账户或服务器已改变，已停止同步。", "The MT5 account or server changed. Sync stopped."], ["缺少 MT5 Python 连接组件，请安装 bridge/requirements.txt。", "MT5 Python dependencies are missing. Install bridge/requirements.txt."], ["缺少时区组件，请安装 tzdata。", "Timezone data is missing. Install tzdata."], ["历史成交过多，请缩短同步日期范围。", "Too many deals. Select a shorter date range."], ["超过单次 2000 个仓位，请缩短同步日期范围。", "More than 2,000 positions. Select a shorter date range."], ["MT5 未返回交易历史，请检查终端连接。", "MT5 returned no history. Check the terminal connection."], ["无法确认当前持仓，本次未同步。", "Open positions could not be verified. Nothing was synced."], ["MT5 读取失败，请确认终端已连接并重试。", "MT5 history could not be read. Check the connection and retry."]])catalog.set(...pair);
  catalog.set("首次同步开仓日期","Earliest opening date to sync");
  catalog.set("开仓时间早于同步起始日，已跳过","Positions opened before the sync start date were skipped");
  catalog.set("已复盘样本","Audited samples");
  patterns.push([/^执行评分样本 (\d+) 笔 · 待复盘 (\d+) 笔$/,m=>`Execution sample: ${m[1]} audited · ${m[2]} pending`]);
  catalog.set("已删除，忽略","Deleted; excluded");
  catalog.set("已跳过你删除的订单","Previously deleted trades were excluded");
  for(const pair of [["样本", "Sample"], ["无记录", "No records"], ["当前没有可绘制的有效样本。", "No valid samples to plot in this range."], ["执行分与结果分布", "Execution score vs outcome"], ["每个点是一笔已复盘交易；点击查看原始记录。", "Each point is an audited trade. Select a point to review its source."], ["MFE 与离场结果", "MFE vs realised R"], ["仅展示已补录且口径一致的 MFE；点击查看来源交易。", "Only recorded, internally consistent MFE is shown. Select a point for its trade."], ["尚无已复盘且有评分的交易。", "No audited trades with execution scores yet."], ["尚未记录有效 MFE，请在交易详情补录后查看。", "No valid MFE recorded yet. Add it in the trade details first."], ["执行分（%）", "Execution score (%)"], ["最大有利波动（R）", "Maximum favourable excursion (R)"], ["最终结果（R）", "Final result (R)"], ["圆点为 BUY，三角为 SELL。图表描述记录之间的关系，不推断因果。", "Circles are BUY; triangles are SELL. These relationships describe records, not causation."], ["交易时段热力图", "Trading time heatmap"], ["按开仓日期与小时分组，观察同一时间段的累计 R。", "Cumulative R grouped by opening weekday and hour."], ["点击有记录的格子，查看对应交易。", "Select a populated cell to see its source trades."], ["红：负 R · 蓝：保本 · 绿：正 R · 灰：无记录", "Red: negative R · Blue: BE · Green: positive R · Grey: no records"], ["日期与小时使用应用时区。颜色强度只比较当前筛选范围，不代表稳定优势。", "Dates and hours use the application timezone. Colour intensity compares only this filtered sample, not a proven edge."], ["仅列出前 50 笔来源交易。", "Only the first 50 source trades are listed."], ["品种 × 方向热力矩阵", "Symbol × direction matrix"], ["模型 × 方向热力矩阵", "Model × direction matrix"], ["每格同时展示指标与有效样本；点击格子查看来源交易。", "Each cell shows its metric and valid sample count. Select a cell for the source trades."], ["执行分仅使用已复盘样本；少于 20 笔只作观察，不判断模型有效性。", "Execution scores use audited trades only. Fewer than 20 trades are exploratory, not evidence of model validity."], ["滚动交易表现", "Rolling performance"], ["只绘制完整窗口，不用不足窗口的数据补齐曲线。", "Only complete windows are plotted. Incomplete windows stay missing."], ["当前记录不足完整窗口", "Not enough records for this window"], ["窗口平均 R", "Window average R"], ["窗口胜率", "Window win rate"], ["完整窗口", "Complete windows"], ["保本计入胜率分母。", "Breakeven trades remain in the win-rate denominator."], ["上图使用 R 轴，下图使用百分比轴；两图使用相同交易顺序。", "The upper pane uses R; the lower pane uses percentages. Both follow the same trade sequence."], ["按交易", "By trade"], ["按交易日", "By trading day"], ["该点交易数", "Trades at this point"], ["胜率（%）", "Win rate (%)"], ["当前少于 20 笔记录，图表仅描述已有样本，不判断稳定优势。", "Fewer than 20 trades: charts describe the recorded sample, not a proven edge."], ["感受与下一笔平均 R", "Feeling vs next-trade average R"], ["按已配对的来源感受分组，保本计入样本。", "Grouped by the preceding recorded feeling, including breakeven outcomes."], ["感受与下一笔执行分", "Feeling vs next-trade execution score"], ["仅统计已完成复盘的下一笔交易。", "Only next trades with completed audits are scored."]])catalog.set(...pair);
  catalog.set("圆点为 BUY，三角为 SELL。同坐标交易可能重叠，可从来源列表查看。","Circles are BUY; triangles are SELL. Overlapping trades remain accessible in the source list.");
  catalog.set("查看来源交易","View source trades");
  catalog.set("图表仅描述记录之间的关系，不推断因果。","Charts describe recorded relationships, not causation.");
  for(const pair of [["放大图表", "Expanded chart"], ["放大", "Expand"], ["放大查看", "Expand chart"], ["关闭放大图表", "Close expanded chart"], ["缩小图表", "Zoom out"], ["继续放大图表", "Zoom in"], ["还原大小", "Reset size"], ["图表缩放控制", "Chart zoom controls"], ["按 Esc 关闭；放大后可滚动查看，关闭后恢复原位置。", "Press Esc to close. Scroll to inspect enlarged content; closing restores its original position."], ["关闭 ×", "Close ×"], ["图表", "Chart"]])catalog.set(...pair);
  for(const pair of [["模型示例图", "Setup reference photos"], ["关闭示例图", "Close reference photo"], ["示例图暂时无法读取，请重新打开模型查看。", "This reference photo is unavailable. Reopen the setup to check it."], ["示例图暂时无法读取", "Reference photo unavailable"], ["← 上一张", "← Previous"], ["下一张 →", "Next →"], ["打开原图 ↗", "Open original ↗"], ["放大查看模型示例图", "Enlarge setup reference photo"], ["查看示例图", "View reference photos"], ["查看大图", "Enlarge photo"], ["上传示意图或标注截图，让这个 Setup 的形态一目了然。", "Add diagrams or annotated screenshots to show what this setup looks like."], ["＋ 添加示例图", "＋ Add reference photos"], ["添加模型示例图", "Add setup reference photos"], ["还没有示例图，保存文字模型后也可随时补充。", "No reference photos yet. You can add them after saving the setup."], ["最多 4 张，支持 PNG、JPEG、WebP；单次上传合计不超过 12 MB。第一张作为模型封面。", "Up to 4 PNG, JPEG or WebP photos. New uploads must total 12 MB or less. The first photo is the cover."], ["示例说明（选填）", "Photo caption (optional)"], ["例如：入场前的结构与触发位置", "e.g. Structure and trigger location before entry"], ["每个模型最多保存 4 张示例图。", "Each setup supports up to 4 reference photos."], ["请上传 PNG、JPEG 或 WebP 示例图。", "Choose PNG, JPEG or WebP reference photos."], ["本次上传的示例图合计不能超过 12 MB。", "New reference photos must total 12 MB or less."], ["无法读取示例图，请重新选择图片。", "Unable to read the reference photo. Select it again."], ["模型示例图路径无效或重复，请重新打开模型。", "A reference photo path is invalid or duplicated. Reopen the setup."], ["示例图不属于此模型，请使用上传按钮添加图片。", "This reference photo does not belong to this setup. Add it with the upload button."], ["请使用模型示例图上传控件选择图片。", "Choose photos using the setup reference upload control."], ["模型图片上传不完整，请重新选择图片。", "Reference photo upload is incomplete. Select the photos again."], ["模型图片上传格式无效。", "Invalid reference photo upload format."], ["模型图片与评估标准格式无效。", "Invalid reference photo or criteria data."], ["模型不存在、已归档或已被其他页面更新，请重新打开最新版本。", "This setup is missing, archived or updated elsewhere. Reopen the latest version."], ["示例图说明与上传图片数量不一致。", "Photo captions do not match the number of uploaded photos."]])catalog.set(...pair);
  catalog.set("暂无示例图","No reference photos yet");
  function core(source){if(catalog.has(source))return catalog.get(source);for(const [pattern,format]of patterns){const match=source.match(pattern);if(match)return format(match);}return source;}
  function t(value){const text=String(value??'');if(language!=='en')return text;const match=text.match(/^(\s*)([\s\S]*?)(\s*)$/);return match[1]+core(match[2])+match[3];}
  const texts=new WeakMap(),attrs=new WeakMap();
  const userContent='[data-i18n-skip],[translate="no"],#aiReport,.ai-report,.dynamic-rule-list strong,.dynamic-rule-list small,.ai-check-line>span,.setup-model-card-name h3,.setup-model-card-description,.setup-model-rule-preview li>span,.setup-model-glyph,#importModel option:not([value=""])';
  function text(node){const parent=node.parentElement;if(!parent||parent.closest('script,style,textarea,input,code,pre,svg,canvas')||parent.closest(userContent))return;const option=parent.closest('option');if(option&&!option.hasAttribute('value'))return;const current=node.nodeValue||'',previous=texts.get(node),source=previous&&current===previous.output?previous.source:current,output=t(source);if(output!==current)node.nodeValue=output;texts.set(node,{source,output});}
  function attributes(element){if(element.closest('[data-i18n-skip],[translate="no"],script,style,code,pre'))return;let records=attrs.get(element);if(!records){records={};attrs.set(element,records);}for(const name of ['placeholder','title','aria-label','alt']){if(!element.hasAttribute(name))continue;const current=element.getAttribute(name),previous=records[name],source=previous&&current===previous.output?previous.source:current,output=t(source);if(output!==current)element.setAttribute(name,output);records[name]={source,output};}}
  let observer=null,queued=false,refreshing=false;
  const options={childList:true,subtree:true,characterData:true,attributes:true,attributeFilter:['placeholder','title','aria-label','alt']};
  function refresh(){if(refreshing||!document.body)return;refreshing=true;observer?.disconnect();try{const walker=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT);let node;while((node=walker.nextNode()))text(node);document.body.querySelectorAll('[placeholder],[title],[aria-label],[alt]').forEach(attributes);const title=document.querySelector('title');if(title?.firstChild)text(title.firstChild);document.documentElement.lang=language;document.documentElement.dataset.language=language;const select=document.getElementById('languageSelect');if(select)select.value=language;}finally{refreshing=false;observer?.observe(document.body,options);}}
  function schedule(){if(queued)return;queued=true;requestAnimationFrame(()=>{queued=false;refresh();});}
  function setLanguage(value,persist=true){const next=normalize(value),changed=next!==language;language=next;if(persist){try{localStorage.setItem(storageKey,language);}catch{}try{if(window.JournalPreferences)window.JournalPreferences.write({...window.JournalPreferences.read(),language});}catch{}}refresh();if(changed)window.dispatchEvent(new CustomEvent('journal-language-changed',{detail:{language}}));return language;}
  function initialize(){observer=new MutationObserver(schedule);refresh();document.getElementById('languageSelect')?.addEventListener('change',event=>setLanguage(event.target.value));window.addEventListener('storage',event=>{if(event.key===storageKey)setLanguage(event.newValue,false);});}
  const api={getLanguage:()=>language,setLanguage,t,refresh};
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initialize,{once:true});else initialize();
  return api;
})();
