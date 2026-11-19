'use strict';
(() => {
  const $=id=>document.getElementById(id);
  if(!$('evidenceTimeline'))return;
  const stages={PLAN:'盘前计划',ENTRY:'入场执行',MANAGEMENT:'止损管理',EXIT:'离场结果'};
  const state={trade:null,data:null,stage:'ALL',sequence:0,busy:false,loaded:false};
  const activeWrites=new Set();
  const t=value=>window.JournalI18n?.t(value)??value;
  const mask=value=>window.JournalPreferences.maskDollarAmounts(String(value??''));
  const node=(tag,cls,text)=>{const el=document.createElement(tag);if(cls)el.className=cls;if(text!==undefined)el.textContent=mask(text);return el;};
  const text=(id,value)=>{$(id).textContent=mask(value);};
  const imagePath=value=>/^uploads\/[A-Za-z0-9_-]+\.png$/.test(value??'')?value:null;
  const message=(value,error=false)=>{const id=error?'evidenceError':'evidenceMessage';text(id,value);$(id).hidden=!value;};
  async function api(action,body,id=state.trade?.id){
    const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),95000);
    try{
      const form=body instanceof FormData;
      const response=await fetch(`api.php?action=${action}${body?'':`&trade_id=${encodeURIComponent(id)}`}`,{method:body?'POST':'GET',credentials:'same-origin',cache:'no-store',signal:controller.signal,headers:{Accept:'application/json',...(body?{'X-CSRF-Token':document.querySelector('meta[name="csrf-token"]').content,...(form?{}:{'Content-Type':'application/json'})}:{})},...(body?{body:form?body:JSON.stringify(body)}:{})});
      let result;try{result=await response.json();}catch{throw new Error('服务器未返回有效数据，请确认 PHP 和数据库正在运行。');}
      if(!response.ok||result.ok!==true)throw new Error(result.message||'证据操作未完成，请重试。');
      return result;
    }catch(error){if(error.name==='AbortError')throw new Error('请求超时，请重新读取确认结果，避免重复提交。');throw error;}
    finally{clearTimeout(timer);}
  }
  function controls(){
    const disabled=state.busy||!state.loaded;
    $('evidenceTimeline').classList.toggle('is-busy',state.busy);
    for(const el of $('evidenceForm').elements)el.disabled=disabled;
    source();
    $('evidenceReview').disabled=disabled||!state.data?.items?.length;
    $('evidenceSave').disabled=disabled||(state.data?.items?.filter(item=>!item.is_legacy).length??0)>=(state.data?.max_items??20);
    $('evidenceSave').textContent=t(state.busy?'正在保存证据…':'保存阶段证据');
    $('evidenceReview').textContent=t(state.busy?'处理中…':'核查整条时间线');
    $('evidenceItems').querySelectorAll('button').forEach(el=>el.disabled=disabled);
  }
  function source(){
    const form=$('evidenceForm'),upload=form.elements.source_type.value==='UPLOAD';
    $('evidenceLinkField').hidden=upload;$('evidenceUploadField').hidden=!upload;
    form.elements.tv_url.required=!upload;form.elements.tv_url.disabled=upload||state.busy||!state.loaded;
    form.elements.screenshot.required=upload;form.elements.screenshot.disabled=!upload||state.busy||!state.loaded;
  }
  function render(){
    const data=state.data;if(!data)return;
    text('evidenceCount',`${data.items.length} · ${t('阶段证据')}`);
    $('evidenceStages').replaceChildren();
    for(const [stage,label]of Object.entries({ALL:'全部',...stages})){
      const button=node('button',state.stage===stage?'active':'',t(label));button.type='button';button.setAttribute('aria-pressed',String(state.stage===stage));
      button.append(node('strong','',stage==='ALL'?data.items.length:data.stage_counts[stage]??0));
      button.addEventListener('click',()=>{state.stage=stage;render();});$('evidenceStages').append(button);
    }
    const items=data.items.filter(item=>state.stage==='ALL'||item.stage===state.stage);$('evidenceItems').replaceChildren();
    if(!items.length)$('evidenceItems').append(node('p','evidence-empty',t('此阶段还没有截图。添加当时的图表与决策依据，补齐复盘证据。')));
    for(const item of items){
      const card=node('article','evidence-item'),head=node('div','evidence-item-head');head.append(node('strong','evidence-stage',t(stages[item.stage]??item.stage)));
      const time=node('time','',item.occurred_at);time.dateTime=item.occurred_at.replace(' ','T');head.append(time);
      if(item.is_legacy)head.append(node('span','evidence-legacy',t('原交易图表')));
      else{const remove=node('button','',t('删除证据'));remove.type='button';remove.addEventListener('click',()=>removeItem(item));head.append(remove);}
      card.append(head);const path=imagePath(item.local_image_path);
      if(path){const link=node('a','evidence-image-link');link.href=path;link.target='_blank';link.rel='noopener';link.setAttribute('aria-label',t('打开高清本地截图'));const img=node('img');img.src=path;img.alt=t(stages[item.stage])+' · '+item.occurred_at;img.loading='lazy';img.addEventListener('error',()=>{link.replaceWith(node('p','evidence-empty',t('此记录暂无可用截图')));},{once:true});link.append(img);card.append(link);}
      if(item.notes){const note=node('p','evidence-item-note',item.is_legacy?t(item.notes):item.notes);if(!item.is_legacy)note.setAttribute('data-i18n-skip','');card.append(note);}
      $('evidenceItems').append(card);
    }
    const review=data.review;
    text('evidenceReviewStatus',review?(review.is_stale?t('证据或自评已更新，请重新核查时间线。'):`${t(review.status==='VERIFIED'?'AI 时间线核查':'本地证据完整性检查')} · ${review.created_at}`):t('尚未核查。补齐证据后，可按保存的模型进行联合审阅。'));
    $('evidenceReport').hidden=!review;text('evidenceReport',review?.analysis??'');$('evidenceChecks').replaceChildren();
    const labels={PASS:'已确认',FAIL:'证据不支持',UNKNOWN:'截图不足以判断'};
    for(const [id,result]of Object.entries(review?.checks??{})){const row=node('div'),label=node('span','',state.trade?.model_snapshot?.rules?.find(rule=>rule.id===id)?.label??id);label.setAttribute('data-i18n-skip','');row.append(label,node('strong',result.toLowerCase(),t(labels[result]??labels.UNKNOWN)));$('evidenceChecks').append(row);}
    controls();window.JournalI18n?.refresh();
  }
  async function load(){
    const id=state.trade?.id;if(!id)return;
    if(activeWrites.has(id)){state.busy=true;state.reloadAfterMutation=true;controls();return;}
    const sequence=++state.sequence;
    state.loaded=false;state.data=null;message('');message('',true);$('evidenceReload').hidden=true;
    text('evidenceCount','—');$('evidenceStages').replaceChildren();text('evidenceReviewStatus','');text('evidenceReport','');$('evidenceReport').hidden=true;$('evidenceChecks').replaceChildren();
    $('evidenceItems').replaceChildren(node('p','evidence-empty',t('正在读取阶段证据…')));controls();
    try{const data=await api('evidence',null,id);if(sequence!==state.sequence)return;state.data=data;state.loaded=true;render();}
    catch(error){if(sequence!==state.sequence)return;message(t(error.message),true);$('evidenceReload').hidden=false;}
  }
  async function mutate(action,payload,success){
    if(state.busy||!state.loaded)return;const id=state.trade.id,sequence=++state.sequence;activeWrites.add(id);state.busy=true;message('');message('',true);controls();
    try{const data=await api(action,payload,id);if(state.trade?.id!==id||sequence!==state.sequence)return;state.data=data;success?.();message(t(data.message||'证据已更新。'));render();}
    catch(error){if(state.trade?.id===id&&sequence===state.sequence)message(t(error.message),true);}
    finally{activeWrites.delete(id);if(state.trade?.id===id){state.busy=false;if(state.reloadAfterMutation||sequence!==state.sequence){state.reloadAfterMutation=false;load();}else controls();}}
  }
  function removeItem(item){if(state.busy||!window.confirm(t('确认删除这张阶段证据？原交易截图与执行分不会改变。')))return;mutate('evidence_delete',{trade_id:state.trade.id,id:item.id});}
  $('evidenceForm').addEventListener('submit',event=>{
    event.preventDefault();const form=event.currentTarget;if(!form.reportValidity())return;
    const file=form.elements.screenshot.files[0];if(form.elements.source_type.value==='UPLOAD'&&file?.size>12*1024*1024){message(t('截图最大支持 12 MB。'),true);return;}
    const data=new FormData(form);data.set('trade_id',state.trade.id);if(form.elements.source_type.value!=='UPLOAD')data.delete('screenshot');
    mutate('evidence_save',data,()=>{form.elements.notes.value='';form.elements.tv_url.value='';form.elements.screenshot.value='';$('evidenceAddPanel').open=false;});
  });
  $('openEvidenceTimeline')?.addEventListener('click',()=>$('evidenceTimeline').scrollIntoView({behavior:'smooth',block:'start'}));
  $('evidenceSource').addEventListener('change',source);
  $('evidenceReload').addEventListener('click',load);
  $('evidenceReview').addEventListener('click',()=>mutate('evidence_review',{trade_id:state.trade.id,language:window.JournalI18n?.getLanguage()??'zh-CN'}));
  window.addEventListener('journal-trade-detail',event=>{
    const trade=event.detail?.trade;if(!trade)return;
    const changed=state.trade?.id!==trade.id;state.trade=trade;
    if(changed){state.busy=activeWrites.has(trade.id);state.reloadAfterMutation=false;state.stage='ALL';state.loaded=false;state.data=null;++state.sequence;$('evidenceStages').replaceChildren();text('evidenceCount','—');text('evidenceReviewStatus','');text('evidenceReport','');$('evidenceReport').hidden=true;$('evidenceChecks').replaceChildren();$('evidenceItems').replaceChildren();$('evidenceForm').reset();$('evidenceForm').elements.occurred_at.value=trade.trade_time.replace(' ','T');$('evidenceAddPanel').open=false;}
    load();
  });
  window.addEventListener('journal-language-changed',()=>{if(state.data)render();});
})();
