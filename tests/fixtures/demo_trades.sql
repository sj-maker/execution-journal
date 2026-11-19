-- Isolated test fixture only. Never load this file into the daily journal.
-- Select a dedicated *_test database before running these statements.
-- 仅 R 数据；保留的 net_pnl 列仅为旧版兼容，所有新数据均不写入货币金额。
-- 演示图是本地代码绘制的示意图，绝非真实TradingView截图。
-- 每个 INSERT 独立检查 seed_key；不更新、覆盖用户已经修改的演示记录。
INSERT INTO trades (symbol,direction,trade_time,time_since_last_loss_mins,r_multiple,net_pnl,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes,seed_key)
SELECT 'NAS100','BUY',TIMESTAMP(DATE_SUB(CURRENT_DATE,INTERVAL 12 DAY),'09:45:00'),NULL,2.50,NULL,'','assets/demo-chart.svg',1,1,1,1,'CALM','CALM',100,
'未启用 AI 视觉分析，已按本地 SOP 规则完成评分',
'【演示 01】纽约盘前扫低点，强势位移形成 iFVG，回补限价入场。突破 MSS 后移保本，按计划 2.5R 止盈。示意图仅供体验界面。','demo-perfect-win'
WHERE NOT EXISTS (SELECT 1 FROM trades WHERE seed_key='demo-perfect-win');

INSERT INTO trades (symbol,direction,trade_time,time_since_last_loss_mins,r_multiple,net_pnl,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes,seed_key)
SELECT 'XAUUSD','SELL',TIMESTAMP(DATE_SUB(CURRENT_DATE,INTERVAL 10 DAY),'10:15:00'),NULL,-1.00,NULL,'','assets/demo-chart.svg',1,1,1,1,'CALM','CALM',100,
'未启用 AI 视觉分析，已按本地 SOP 规则完成评分',
'【演示 02】扫 Session 高点后出现向下位移，iFVG 挂单成交。MSS 未触发前保留原止损，正常亏损 -1R。接受模型成本，执行仍是满分。','demo-perfect-loss'
WHERE NOT EXISTS (SELECT 1 FROM trades WHERE seed_key='demo-perfect-loss');

INSERT INTO trades (symbol,direction,trade_time,time_since_last_loss_mins,r_multiple,net_pnl,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes,seed_key)
SELECT 'NAS100','BUY',TIMESTAMP(DATE_SUB(CURRENT_DATE,INTERVAL 10 DAY),'10:23:00'),8,-1.00,NULL,'','assets/demo-chart.svg',1,1,1,1,'REVENGE','CALM',50,
'未启用 AI 视觉分析，已按本地 SOP 规则完成评分',
'【演示 03】上一笔止损仅过 8 分钟就急着扳回。虽然自评四项全勾，系统仍强制标记报复性交易并扣 50 分。','demo-eight-minute-revenge'
WHERE NOT EXISTS (SELECT 1 FROM trades WHERE seed_key='demo-eight-minute-revenge');

INSERT INTO trades (symbol,direction,trade_time,time_since_last_loss_mins,r_multiple,net_pnl,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes,seed_key)
SELECT 'EURUSD','BUY',TIMESTAMP(DATE_SUB(CURRENT_DATE,INTERVAL 8 DAY),'15:10:00'),3167,0.00,NULL,'','assets/demo-chart.svg',1,1,1,0,'EARLY_BE_PANIC','EARLY_BE_PANIC',60,
'未启用 AI 视觉分析，已按本地 SOP 规则完成评分',
'【演示 04】入场正确，但 MSS 尚未突破就因恐惧提前移 BE，回踩时被保本扫掉。三项得 75 分，过早保本再扣 15 分。','demo-early-be'
WHERE NOT EXISTS (SELECT 1 FROM trades WHERE seed_key='demo-early-be');

INSERT INTO trades (symbol,direction,trade_time,time_since_last_loss_mins,r_multiple,net_pnl,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes,seed_key)
SELECT 'NAS100','BUY',TIMESTAMP(DATE_SUB(CURRENT_DATE,INTERVAL 6 DAY),'14:40:00'),6017,-1.00,NULL,'','assets/demo-chart.svg',1,1,0,1,'FOMO_CHASE','FOMO_CHASE',35,
'未启用 AI 视觉分析，已按本地 SOP 规则完成评分',
'【演示 05】看见大阳线怕错过，未等回到 iFVG 就市价追入。三项得 75 分，FOMO 扣 40 分；标签和漏勾不会重复扣分。','demo-fomo'
WHERE NOT EXISTS (SELECT 1 FROM trades WHERE seed_key='demo-fomo');

INSERT INTO trades (symbol,direction,trade_time,time_since_last_loss_mins,r_multiple,net_pnl,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes,seed_key)
SELECT 'XAUUSD','SELL',TIMESTAMP(DATE_SUB(CURRENT_DATE,INTERVAL 4 DAY),'20:35:00'),3235,2.00,NULL,'','assets/demo-chart.svg',1,1,1,1,'CALM','CALM',100,
'未启用 AI 视觉分析，已按本地 SOP 规则完成评分',
'【演示 06】充分冷却后按模型执行，扫高点、位移、iFVG 限价、MSS 后保本，固定目标 2R。','demo-calm-return'
WHERE NOT EXISTS (SELECT 1 FROM trades WHERE seed_key='demo-calm-return');

INSERT INTO trades (symbol,direction,trade_time,time_since_last_loss_mins,r_multiple,net_pnl,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes,seed_key)
SELECT 'EURUSD','SELL',TIMESTAMP(DATE_SUB(CURRENT_DATE,INTERVAL 2 DAY),'15:32:00'),5812,1.80,NULL,'','assets/demo-chart.svg',1,1,1,1,'CALM','CALM',100,
'未启用 AI 视觉分析，已按本地 SOP 规则完成评分',
'【演示 07】伦敦盘扫 Session 高点后耐心等回补。按照结构确认移动止损，兑现 1.8R。专注过程而非金额。','demo-process-win'
WHERE NOT EXISTS (SELECT 1 FROM trades WHERE seed_key='demo-process-win');

INSERT INTO trades (symbol,direction,trade_time,time_since_last_loss_mins,r_multiple,net_pnl,tv_url,local_image_path,liquidity_raided,ifvg_formed,ifvg_limit_entry,mss_be_followed,emotion_tag,self_emotion_tag,execution_score,ai_analysis,notes,seed_key)
SELECT 'NAS100','BUY',TIMESTAMP(DATE_SUB(CURRENT_DATE,INTERVAL 1 DAY),'21:07:00'),7587,-0.50,NULL,'','assets/demo-chart.svg',0,1,0,0,'FOMO_CHASE','BOREDOM',0,
'未启用 AI 视觉分析，已按本地 SOP 规则完成评分',
'【演示 08】无聊开图，没等流动性猎取就追涨，提前移动止损后小亏退出。基础 25 分，追单扣 40 分、提前保本扣 15 分，最低为 0 分。','demo-boredom-chase'
WHERE NOT EXISTS (SELECT 1 FROM trades WHERE seed_key='demo-boredom-chase');
