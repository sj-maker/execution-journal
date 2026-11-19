<?php
declare(strict_types=1);

/** Pure in-memory statement parsing. Raw monetary values must never be persisted. */
const STATEMENT_MAX_BYTES = 8 * 1024 * 1024;
const STATEMENT_MAX_ROWS = 2000;

function statementUtf8(string $bytes): array
{
    if ($bytes === '' || strlen($bytes) > STATEMENT_MAX_BYTES) throw new InvalidArgumentException('账单不能为空，且不得超过 8 MB。');
    $encoding = 'UTF-8';
    if (str_starts_with($bytes, "\xFF\xFE\x00\x00") || str_starts_with($bytes, "\x00\x00\xFE\xFF")) throw new InvalidArgumentException('暂不支持 UTF-32 账单，请导出 UTF-8 或 UTF-16。');
    if (str_starts_with($bytes, "\xFF\xFE")) { $encoding='UTF-16LE';$bytes=substr($bytes,2); }
    elseif (str_starts_with($bytes,"\xFE\xFF")) { $encoding='UTF-16BE';$bytes=substr($bytes,2); }
    elseif (str_starts_with($bytes,"\xEF\xBB\xBF")) $bytes=substr($bytes,3);
    elseif (str_contains(substr($bytes,0,512),"\0")) {
        $even=$odd=0;$length=min(strlen($bytes),512);
        for($i=0;$i<$length;$i++)if($bytes[$i]==="\0"){$i%2?$odd++:$even++;}
        $encoding=$odd>$even?'UTF-16LE':'UTF-16BE';
    } elseif (preg_match('//u',$bytes)!==1) {
        $encoding=function_exists('mb_detect_encoding') ? (mb_detect_encoding($bytes,['Windows-1252','GB18030'],true) ?: '') : 'Windows-1252';
        if($encoding==='')throw new InvalidArgumentException('无法识别账单编码，请重新导出 UTF-8 或 UTF-16。');
    }
    if ($encoding!=='UTF-8') {
        if(!function_exists('iconv'))throw new RuntimeException('读取此账单需要启用 PHP iconv 扩展。');
        $decoded=@iconv($encoding,'UTF-8',$bytes);
        if($decoded===false)throw new InvalidArgumentException('账单编码转换失败，请重新导出文件。');
        $bytes=$decoded;
    }
    if(preg_match('//u',$bytes)!==1 || str_contains($bytes,"\0"))throw new InvalidArgumentException('账单包含无效编码或二进制内容。');
    return [str_replace(["\r\n","\r"],"\n",$bytes),$encoding];
}

function statementCell(string $text): string
{
    return trim(str_replace(["\xC2\xA0","\xE2\x80\xAF","\xE2\x80\x8E","\xE2\x80\x8F"],[' ',' ','',''],$text));
}

/** Numeric conversion does not log, save or echo the original value. */
function statementDecimal(string $raw,bool $allowCurrency=false): string
{
    $value=statementCell($raw);
    $negative=false;
    if(preg_match('/^\((.*)\)$/usD',$value,$m)){$negative=true;$value=trim($m[1]);}
    if($allowCurrency) {
        $value=preg_replace('/^([+\-−])\s*(?:(?:USD|EUR|GBP|JPY|CNY|RMB|MYR|AUD|CAD|CHF|SGD|HKD|NZD|US\$|HK\$|SG\$|RM)|[$€£¥￥])\s*/iu', '$1', $value);
        $value=preg_replace('/^(?:(?:USD|EUR|GBP|JPY|CNY|RMB|MYR|AUD|CAD|CHF|SGD|HKD|NZD|US\$|HK\$|SG\$|RM)|[$€£¥￥])\s*/iu','',$value);
        $value=preg_replace('/\s*(?:(?:USD|EUR|GBP|JPY|CNY|RMB|MYR|AUD|CAD|CHF|SGD|HKD|NZD|RM)|[$€£¥￥])$/iu','',$value);
        $value=trim((string)$value);
    }
    $value=str_replace('−','-',$value);
    if(!preg_match('/^[+-]?(?:\d[\d.,\x20\x27]*|[.,]\d+)$/D',$value))throw new InvalidArgumentException('数值格式无效。');
    $sign='';
    if($value[0]==='-'||$value[0]==='+'){$sign=$value[0]==='-'?'-':'';$value=substr($value,1);}
    if($negative&&$sign==='-')throw new InvalidArgumentException('数值符号重复。');
    if($negative)$sign='-';
    // Spaces and apostrophes may group thousands, but may not separate arbitrary digits.
    if(str_contains($value,' ')||str_contains($value,"'")) {
        if(!preg_match('/^\d{1,3}(?:[\x20\x27]\d{3})+(?:[.,]\d+)?$/D',$value))throw new InvalidArgumentException('数值分组格式无效。');
        $value=str_replace([' ',"'"],'',$value);
    }
    $dot=strrpos($value,'.');$comma=strrpos($value,',');
    if($dot!==false&&$comma!==false) {
        $decimal=$dot>$comma?'.':',';$group=$decimal==='.'?',':'.';
        $parts=explode($decimal,$value);
        if(count($parts)!==2||!preg_match('/^\d{1,3}(?:'.preg_quote($group,'/').'\d{3})+$/D',$parts[0])||!ctype_digit($parts[1]))throw new InvalidArgumentException('数值分隔符无效。');
        $value=str_replace($group,'',$parts[0]).'.'.$parts[1];
    } elseif($comma!==false) {
        $count=substr_count($value,',');
        if($count>1) {
            if(!preg_match('/^\d{1,3}(?:,\d{3})+$/D',$value))throw new InvalidArgumentException('数值分隔符无效。');
            $value=str_replace(',','',$value);
        } else {
            // A lone comma with three trailing digits is a thousands group.
            $value=$allowCurrency&&preg_match('/^[1-9]\d{0,2},\d{3}$/D',$value)?str_replace(',','',$value):str_replace(',','.',$value);
        }
    } elseif($dot!==false&&substr_count($value,'.')>1) {
        if(!preg_match('/^\d{1,3}(?:\.\d{3})+$/D',$value))throw new InvalidArgumentException('数值分隔符无效。');
        $value=str_replace('.','',$value);
    }
    if(!preg_match('/^(\d*)(?:\.(\d+))?$/D',$value,$m))throw new InvalidArgumentException('数值格式无效。');
    $integer=ltrim($m[1],'0');$integer=$integer===''?'0':$integer;$fraction=rtrim($m[2]??'','0');
    if(strlen($integer)>15||strlen($fraction)>12)throw new InvalidArgumentException('数值精度超出支持范围。');
    $number=$integer.($fraction!==''?'.'.$fraction:'');
    if(!is_finite((float)$number))throw new InvalidArgumentException('数值超出支持范围。');
    return ($number==='0'?'':$sign).$number;
}

function statementPrice(string $raw): ?string
{
    $raw=statementCell($raw);
    if(in_array($raw,['','-','—','N/A'],true))return null;
    $value=statementDecimal($raw);
    if((float)$value<=0||str_starts_with($value,'-'))throw new InvalidArgumentException('成交价格必须为正数。');
    [$integer,$fraction]=array_pad(explode('.',$value,2),2,'');
    if(strlen($integer)>10)throw new InvalidArgumentException('成交价格超出支持范围。');
    $scaled=(int)($integer.str_pad(substr($fraction,0,6),6,'0'));
    if(isset($fraction[6])&&$fraction[6]>='5')$scaled++;
    if($scaled>=10_000_000_000_000_000)throw new InvalidArgumentException('成交价格超出支持范围。');
    return intdiv($scaled,1_000_000).'.'.str_pad((string)($scaled%1_000_000),6,'0',STR_PAD_LEFT);
}

function normalizeStatementSymbol(string $symbol): string
{
    $symbol=strtoupper(statementCell($symbol));
    if(!preg_match('/^[A-Z0-9][A-Z0-9._\/ -]{0,59}$/D',$symbol))throw new InvalidArgumentException('账单品种格式无效。');
    $base=preg_replace('/(?:[._-](?:CASH|PRO|RAW|ECN|R|M|MINI|MICRO|A|B))$/D','',$symbol);
    $aliases=['NAS100'=>'NAS100','USTEC'=>'NAS100','US100'=>'NAS100','NASUSD'=>'NAS100','NASDAQ'=>'NAS100','XAUUSD'=>'XAUUSD','GOLD'=>'XAUUSD','EURUSD'=>'EURUSD'];
    if(isset($aliases[$base]))return $aliases[$base];
    foreach(['NAS100','USTEC','US100','XAUUSD','GOLD','EURUSD']as$prefix)if(preg_match('/^'.preg_quote($prefix,'/').'[._-][A-Z0-9]+$/D',$symbol))return $aliases[$prefix];
    if(strlen($base)>30)throw new InvalidArgumentException('标准化品种名称超过 30 个字符。');
    return $base;
}

/** A timezone-less broker timestamp is assumed to use the chosen source zone. */
function statementTimestamp(string $raw,?string $timezone=null,?string $dateOrder=null): string
{
    $raw=statementCell($raw);
    $target=defined('APP_TIMEZONE')?(string)APP_TIMEZONE:'Asia/Kuala_Lumpur';
    try{$zone=new DateTimeZone($timezone?:$target);$targetZone=new DateTimeZone($target);}catch(Throwable){throw new InvalidArgumentException('账单时区无效，请使用有效的 IANA 时区。');}
    // Broker export precision beyond seconds cannot be represented in DATETIME.
    $raw=preg_replace('/(?<=\d:\d{2}:\d{2})[.,]\d+(?=\s*(?:Z|[+-]\d{2}:?\d{2})?$)/D','',$raw);
    $formats=['Y-m-d H:i:s','Y-m-d H:i','Y.m.d H:i:s','Y.m.d H:i','Y-m-d\TH:i:s','Y-m-d\TH:i','Y-m-d\TH:i:sP','Y-m-d\TH:i:sO','Y-m-d H:i:sP','Y-m-d H:i:s O','d M Y H:i:s','d M Y H:i'];
    if(preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})\s~D',$raw,$parts)) {
        $first=(int)$parts[1];$second=(int)$parts[2];
        $order=$first>12?'DMY':($second>12?'MDY':($dateOrder?:'DMY'));
        $formats=array_merge($formats,$order==='MDY'?['n/j/Y H:i:s','n/j/Y H:i','m/d/Y H:i:s','m/d/Y H:i','n/j/Y g:i:s A','n/j/Y g:i A']:['j/n/Y H:i:s','j/n/Y H:i','d/m/Y H:i:s','d/m/Y H:i','j/n/Y g:i:s A','j/n/Y g:i A']);
    }
    foreach($formats as$format) {
        $date=DateTimeImmutable::createFromFormat('!'.$format,$raw,$zone);$errors=DateTimeImmutable::getLastErrors();
        if($date!==false&&($errors===false||($errors['warning_count']===0&&$errors['error_count']===0))&&(int)$date->format('Y')>=1000)return $date->setTimezone($targetZone)->format('Y-m-d H:i:s');
    }
    throw new InvalidArgumentException('账单时间格式无效，请使用完整开平仓时间。');
}

function statementHeaderKey(string $value): string
{
    $value=mb_strtolower(statementCell($value),'UTF-8');
    $value=preg_replace('/\((?:utc|gmt)[^)]*\)/iu','',$value);
    return (string)preg_replace('/[^\p{L}\p{N}]/u','',$value);
}

function statementHeaderMap(array $cells,string $source): ?array
{
    $keys=[];foreach($cells as$i=>$cell)$keys[statementHeaderKey((string)$cell)][]=$i;
    $pick=static function(array $aliases)use($keys):?int{foreach($aliases as$key)if(isset($keys[$key]))return $keys[$key][0];return null;};
    $map=['external_ticket_id'=>$pick(['positionid','position','ticket','ticketid','positionticket','id','订单号','持仓单号','仓位','仓位编号']), 'symbol'=>$pick(['symbol','instrument','品种','交易品种']), 'direction'=>$pick(['openingdirection','type','direction','开仓方向','类型','方向']), 'open_time'=>$pick(['openingtime','opentime','entrytime','开仓时间','建仓时间']), 'close_time'=>$pick(['closingtime','closetime','exittime','平仓时间']), 'entry_price'=>$pick(['entryprice','openingprice','openprice','开仓价','开仓价格']), 'close_price'=>$pick(['closingprice','closeprice','exitprice','平仓价','平仓价格']), 'net_amount'=>$pick(['netusd','net','netpnl','netprofit','netcurrency','净盈亏','净利润']), 'profit'=>$pick(['profit','grossprofit','利润','获利','盈利']), 'commission'=>$pick(['commission','commissions','手续费','佣金']), 'swap'=>$pick(['swap','swaps','库存费','隔夜利息'])];
    if($map['net_amount']===null)foreach($keys as$key=>$indices)if(preg_match('/^net(?:usd|eur|gbp|jpy|cny|myr|aud|cad|chf|sgd|hkd|nzd)$/D',(string)$key)){$map['net_amount']=$indices[0];break;}
    $times=$keys['time']??$keys['时间']??[];
    if(count($times)>=2){$map['open_time']??=$times[0];$map['close_time']??=$times[1];}
    elseif(count($times)===1){if($map['open_time']!==null)$map['close_time']??=$times[0];elseif($map['close_time']!==null)$map['open_time']??=$times[0];}
    $prices=$keys['price']??$keys['价格']??[];
    if(count($prices)>=2){$map['entry_price']??=$prices[0];$map['close_price']??=$prices[1];}
    elseif(count($prices)===1){if($map['entry_price']!==null)$map['close_price']??=$prices[0];elseif($map['close_price']!==null)$map['entry_price']??=$prices[0];}
    foreach(['external_ticket_id','symbol','direction','open_time','close_time']as$key)if($map[$key]===null)return null;
    $detected=$map['net_amount']!==null?'ctrader':'mt5';
    $chosen=$source==='auto'?$detected:$source;
    if(($chosen==='ctrader'&&$map['net_amount']===null)||($chosen==='mt5'&&$map['profit']===null))return null;
    return ['source'=>$chosen,'columns'=>$map];
}

function statementSection(array $cells): ?string
{
    $nonempty=array_values(array_filter(array_map('statementCell',$cells),static fn($v)=>$v!==''));
    if(count($nonempty)!==1)return null;
    return match(statementHeaderKey($nonempty[0])){'positions','closedpositions','positionhistory','持仓历史','历史持仓','已平仓持仓','仓位'=>'positions','openpositions','workingorders','orders','deals','summary','results','交易','成交','订单','当前持仓','未平仓持仓'=>'other',default=>null};
}

function statementCsvRows(string $text): array
{
    $best=[];$bestDelimiter=',';$bestScore=-1;
    foreach([',',';',"\t"]as$delimiter) {
        $handle=fopen('php://memory','r+');fwrite($handle,$text);rewind($handle);$rows=[];$score=0;
        try{for($i=0;$i<150&&($cells=fgetcsv($handle,0,$delimiter,'"',''))!==false;$i++){$rows[]=$cells;if(statementHeaderMap($cells,'auto')!==null)$score+=10000;$score+=min(count($cells),20);}}finally{fclose($handle);}
        if($score>$bestScore){$bestScore=$score;$bestDelimiter=$delimiter;}
    }
    $handle=fopen('php://memory','r+');fwrite($handle,$text);rewind($handle);$rows=[];
    try{while(($cells=fgetcsv($handle,0,$bestDelimiter,'"',''))!==false){if(count($rows)>20000)throw new InvalidArgumentException('账单行数过多，请分批导出。');$rows[]=array_map(static fn($v)=>$v===null?'':(string)$v,$cells);}}finally{fclose($handle);}
    return [$rows,$bestDelimiter];
}

function statementHtmlRows(string $html): array
{
    if(!class_exists(DOMDocument::class))throw new RuntimeException('解析 MT5 HTML 报表需要启用 PHP DOM 扩展。');
    if(preg_match('/<!ENTITY\b/i',$html))throw new InvalidArgumentException('报表包含不受支持的实体声明。');
    if(preg_match_all('/<(?:td|th|tr|div|span|p)\b/i',$html)>75000)throw new InvalidArgumentException('HTML 报表结构过大，请缩小导出日期范围。');
    $prior=libxml_use_internal_errors(true);$doc=new DOMDocument();$doc->resolveExternals=false;$doc->substituteEntities=false;
    try{$loaded=$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING|LIBXML_COMPACT);if(!$loaded)throw new InvalidArgumentException('无法读取 HTML 账单表格。');
        $rows=[];$lastTable=null;
        foreach($doc->getElementsByTagName('tr')as$row){
            $table=$row->parentNode;while($table&&$table->nodeName!=='table')$table=$table->parentNode;
            if($table!==$lastTable){$lastTable=$table;$title=null;if($table instanceof DOMElement){foreach($table->childNodes as$child)if($child->nodeName==='caption')$title=statementSection([(string)$child->textContent]);$sibling=$table->previousSibling;while($sibling&&trim((string)$sibling->textContent)==='')$sibling=$sibling->previousSibling;if($sibling)$title??=statementSection([(string)$sibling->textContent]);}if($title)$rows[]=['__section'=>$title];else$rows[]=['__new_table'=>true];}
            $cells=[];foreach($row->childNodes as$cell)if($cell instanceof DOMElement&&in_array(strtolower($cell->nodeName),['td','th'],true))$cells[]=statementCell($cell->textContent);
            if($cells)$rows[]=$cells;
            if(count($rows)>20000)throw new InvalidArgumentException('HTML 报表行数过多，请缩小导出范围。');
        }
        return $rows;
    }finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
}

function parseStatement(string $bytes,string $filename,float $risk=100,string $source='auto',?string $timezone=null): array
{
    if(!is_finite($risk)||$risk<=0||$risk>1_000_000_000)throw new InvalidArgumentException('1R 基准必须为大于 0 的有效数字。');
    if(!in_array($source,['auto','ctrader','mt5'],true))throw new InvalidArgumentException('账单来源无效。');
    $extension=strtolower(pathinfo($filename,PATHINFO_EXTENSION));
    if(!in_array($extension,['csv','html','htm'],true))throw new InvalidArgumentException('仅支持 CSV、HTML 或 HTM 账单。');
    [$text,$encoding]=statementUtf8($bytes);
    $html=$extension!=='csv'||preg_match('/^\s*(?:<!doctype\s+html|<html|<table)\b/i',$text);
    if($html){$inputRows=statementHtmlRows($text);$delimiter=null;}else[$inputRows,$delimiter]=statementCsvRows($text);
    $warnings=[];$result=[];$header=null;$seen=[];$foundHeader=false;$section=null;$hasSections=false;$detectedSource=null;
    foreach($inputRows as$cells)if(($cells['__section']??null)==='positions'||(!isset($cells['__new_table'])&&statementSection($cells)==='positions')){$hasSections=true;break;}
    $dateOrder=null;$dateHeader=null;$dateSection=null;
    // Infer locale only from actual mapped position timestamps. Account headings,
    // comments and unrelated tables must never decide a trade's calendar date.
    foreach($inputRows as$cells) {
        if(isset($cells['__section'])){$dateSection=$cells['__section'];$dateHeader=null;continue;}
        if(isset($cells['__new_table'])){$dateHeader=null;if(!$hasSections)$dateSection=null;continue;}
        $title=statementSection($cells);if($title!==null){$dateSection=$title;$dateHeader=null;continue;}
        if(($hasSections&&$dateSection!=='positions')||(!$hasSections&&$dateSection==='other'))continue;
        if($candidate=statementHeaderMap($cells,$source)){$dateHeader=$candidate;continue;}
        if(!$dateHeader)continue;
        $columns=$dateHeader['columns'];$direction=strtoupper(statementCell((string)($cells[$columns['direction']]??'')));
        if(!in_array($direction,['BUY','SELL','买入','卖出','买','卖'],true))continue;
        foreach(['open_time','close_time']as$key) {
            $cell=(string)($cells[$columns[$key]]??'');
            if(!preg_match('~^(\d{1,2})/(\d{1,2})/\d{4}\s~D',trim($cell),$parts))continue;
            $order=(int)$parts[1]>12?'DMY':((int)$parts[2]>12?'MDY':null);
            if($order){if($dateOrder&&$dateOrder!==$order)throw new InvalidArgumentException('账单中出现不一致的日/月顺序，请重新导出 ISO 日期。');$dateOrder=$order;}
        }
    }
    $ambiguousDates=false;
    foreach($inputRows as$index=>$cells) {
        if(isset($cells['__section'])){$section=$cells['__section'];$header=null;continue;}
        if(isset($cells['__new_table'])){$header=null;if(!$hasSections)$section=null;continue;}
        $title=statementSection($cells);if($title!==null){$section=$title;$header=null;continue;}
        if($hasSections&&$section!=='positions')continue;
        if(!$hasSections&&$section==='other')continue;
        if($candidate=statementHeaderMap($cells,$source)){$header=$candidate;$foundHeader=true;$detectedSource??=$header['source'];if($detectedSource!==$header['source'])throw new InvalidArgumentException('同一账单混有不同平台字段，请分别导入。');
            if($header['source']==='mt5'&&($header['columns']['commission']===null||$header['columns']['swap']===null))$warnings[]='MT5 报表未提供完整 Commission / Swap 列，缺失列按 0 处理，请核对净 R。';
            if($header['columns']['entry_price']===null||$header['columns']['close_price']===null)$warnings[]='报表缺少部分成交价格列，缺失价格将留空。';
            continue;
        }
        if(!$header)continue;
        $map=$header['columns'];$get=static fn($key)=>(isset($map[$key])&&array_key_exists($map[$key],$cells))?statementCell((string)$cells[$map[$key]]):'';
        $direction=strtoupper($get('direction'));if(!in_array($direction,['BUY','SELL','买入','卖出','买','卖'],true))continue;
        if(count($result)>=STATEMENT_MAX_ROWS)throw new InvalidArgumentException('一次最多导入 2000 笔已平仓订单，请缩小导出日期范围。');
        try {
            $ticket=$get('external_ticket_id');if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,63}$/D',$ticket))throw new InvalidArgumentException('订单号格式无效。');
            if($get('close_time')==='')throw new InvalidArgumentException('缺少平仓时间，未导入未平仓记录。');
            foreach(['open_time','close_time']as$key)if(!$dateOrder&&preg_match('~^\d{1,2}/\d{1,2}/\d{4}\s~D',$get($key)))$ambiguousDates=true;
            $opened=statementTimestamp($get('open_time'),$timezone,$dateOrder);$closed=statementTimestamp($get('close_time'),$timezone,$dateOrder);
            if($closed<$opened)throw new InvalidArgumentException('平仓时间早于开仓时间。');
            $net=$header['source']==='ctrader'?(float)statementDecimal($get('net_amount'),true):(float)statementDecimal($get('profit'),true);
            if($header['source']==='mt5')foreach(['commission','swap']as$key)if($map[$key]!==null&&$get($key)!=='')$net+=(float)statementDecimal($get($key),true);
            if(!is_finite($net))throw new InvalidArgumentException('净结果超出支持范围。');
            $netR=$net/$risk;if(!is_finite($netR))throw new InvalidArgumentException('净 R 超出支持范围，请调整 1R 基准。');
            $record=['external_ticket_id'=>$ticket,'import_source'=>$header['source'],'symbol'=>normalizeStatementSymbol($get('symbol')),'direction'=>in_array($direction,['BUY','买入','买'],true)?'BUY':'SELL','open_time'=>$opened,'close_time'=>$closed,'entry_price'=>statementPrice($get('entry_price')),'close_price'=>statementPrice($get('close_price')),'r_multiple'=>round($netR,2),'net_amount'=>$net];
            if(isset($seen[$ticket])) {
                if($seen[$ticket]!==$record)throw new DomainException('同一订单号存在不同成交记录，可能包含分批平仓。请按完整仓位汇总后再导入。');
                $warnings[]='账单内重复出现相同订单，已保留第一条记录。';continue;
            }
            $seen[$ticket]=$record;$result[]=$record;
        }catch(DomainException $error){throw new InvalidArgumentException($error->getMessage());}
        catch(InvalidArgumentException $error){$warnings[]='第 '.($index+1).' 行已跳过：'.$error->getMessage();}
    }
    if(!$foundHeader)throw new InvalidArgumentException('未找到可识别的已平仓持仓表。请导出包含订单号、品种、方向、开平仓时间和净结果的 cTrader CSV 或 MT5 Positions 历史账单。');
    if($ambiguousDates)throw new InvalidArgumentException('账单日期的日/月顺序无法确定。请重新导出 YYYY-MM-DD 或 YYYY.MM.DD 格式，避免关联到错误的交易日期。');
    if(!$result)$warnings[]='未解析到可导入的已平仓买卖订单；余额、挂单、未平仓及无效行不会导入。';
    return ['source'=>$detectedSource??($source==='auto'?'mt5':$source),'rows'=>$result,'warnings'=>array_values(array_unique($warnings)),'encoding'=>$encoding,'delimiter'=>$delimiter];
}
