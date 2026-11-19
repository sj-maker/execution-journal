# MT5 本地只读读取桥

本目录只包含 MT5 成交历史读取器。它不登录或切换账户，不包含下单接口，也不写数据库。先在选定的 MT5 终端手动登录；使用已登录账户读取。安装官方 MetaTrader5 Python 包和 tzdata 后运行：

```powershell
python -m pip install -r bridge/requirements.txt
python bridge/mt5_bridge.py --terminal "C:\Program Files\MetaTrader 5\terminal64.exe" --check
python bridge/mt5_bridge.py --terminal "C:\Program Files\MetaTrader 5\terminal64.exe" --preview --risk-per-1r 100 --journal-timezone Asia/Kuala_Lumpur --since 2026-11-01 --expected-login 123456 --expected-server "Your-Broker-Server"
```

终端路径按实际安装位置替换。`--expected-login` 和 `--expected-server` 用于阻止意外读取已切换的账户；不接受密码参数。首次连接前由用户核对账户和服务器。Python 集成可能启动所选终端。

`--check` 输出连接结果与账户号、服务器、币种代码；不会输出余额、净值或原始成交。`--preview` 输出 JSON 白名单字段，全部净金额只在进程内换算为 R，绝不输出 Profit、Commission、Swap、Fee 金额。1R 基准与账户币种一致；例如币种代码为 USD 时，输入100代表100 USD为1R。

先从时间范围中查找已平仓候选，再按 `position_id` 读取完整生命周期，避免漏掉起始日期之前的开仓手续费。以成交量加权计算开平仓价，包含可归属该仓位的入场及离场佣金、手续费、Swap。仅同步完全平仓订单。部分平仓、仍持仓、缺失开仓、反手、矛盾成交记录均跳过，并以固定警告代码告知。账户级未归属费用只警告，不猜测摊分。单次最多2000个仓位或100000条成交；超限失败而不静默截断。

交易编号保留原始数字 position_id，与现有账单导入去重。调用端须绑定唯一账户和服务器，在未升级为账户级唯一索引之前，不可把不同账户合并导入。

纯测试，不连接终端：

```powershell
python bridge/test_mt5_bridge.py
```

依据：[官方 initialize](https://www.mql5.com/en/docs/python_metatrader5/mt5initialize_py)、[history_deals_get](https://www.mql5.com/en/docs/python_metatrader5/mt5historydealsget_py)、[成交属性](https://www.mql5.com/en/docs/constants/tradingconstants/dealproperties)。本读取器不能证明经纪商返回的历史完整；请核对首次同步预览，未归属费用可能使仓位净 R 与账户整体结算不同。
