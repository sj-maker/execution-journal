'use strict';
(() => {
  const $=id=>document.getElementById(id),form=$('postTradeMentalForm');
  if(!form)return;
  const allowed=new Set(['CALM','RELIEVED','FRUSTRATED','REGRET','OVERCONFIDENT','ANXIOUS','TIRED']);
  const t=value=>window.JournalI18n?.t(String(value??''))??String(value??'');
  const mask=value=>window.JournalPreferences.maskDollarAmounts(String(value??''));
  const drafts=new Map(),inflight=new Set();let activeId=null;
  const note=$('detailPostTradeNotes'),emotion=$('detailPostTradeEmotion');
  const text=(id,value)=>{$(id).textContent=mask(t(value));};
  function draft(){return drafts.get(activeId);}
  function controls(){const current=draft(),busy=inflight.has(activeId);form.setAttribute('aria-busy',String(busy));emotion.disabled=busy||!current;note.disabled=busy||!current;$('postTradeMentalSave').disabled=busy||!current;$('rewritePostTradeMental').disabled=busy||!current;text('postTradeMentalSave',busy?'正在保存感受…':'保存交易后感受');}
  function render(){const current=draft();if(!current){controls();return;}
    if(emotion.value!==current.emotion)emotion.value=current.emotion;
    const visible=mask(current.notes);if(note.value!==visible)note.value=visible;note.readOnly=visible!==current.notes;$('postTradeMentalPrivacy').hidden=!note.readOnly;
    text('postTradeMentalSaved',current.dirty?'有未保存的感受':current.saved?'感受已保存':'未记录');
    text('postTradeMentalError',current.error??'');$('postTradeMentalError').hidden=!current.error;controls();window.JournalI18n?.refresh();
  }
  function capture(){const current=draft();if(!current)return;
    current.emotion=allowed.has(emotion.value)?emotion.value:'';
    if(!note.readOnly)current.notes=note.value;
    current.dirty=true;current.error='';render();
  }
  window.addEventListener('journal-trade-detail',event=>{const trade=event.detail?.trade,id=Number(trade?.id);if(!Number.isSafeInteger(id)||id<1)return;activeId=id;
    const previous=drafts.get(id);
    if(!previous||(!previous.dirty&&!inflight.has(id)))drafts.set(id,{emotion:allowed.has(trade.post_trade_emotion)?trade.post_trade_emotion:'',notes:String(trade.post_trade_notes??''),dirty:false,saved:Boolean(trade.post_trade_emotion||trade.post_trade_notes),error:''});
    render();
  });
  emotion.addEventListener('change',capture);
  note.addEventListener('input',capture);
  $('openPostTradeMental')?.addEventListener('click',()=>{form.scrollIntoView({behavior:'smooth',block:'nearest'});emotion.focus({preventScroll:true});});
  $('rewritePostTradeMental').addEventListener('click',()=>{const current=draft();if(!current||inflight.has(activeId))return;current.notes=mask(current.notes);current.dirty=true;current.error='';render();note.focus();});
  form.addEventListener('submit',async event=>{
    event.preventDefault();const id=activeId,current=draft();if(!current||inflight.has(id)||!form.reportValidity())return;
    current.emotion=allowed.has(emotion.value)?emotion.value:'';if(!note.readOnly)current.notes=note.value;
    const payload={id,post_trade_emotion:current.emotion,post_trade_notes:current.notes};
    current.dirty=true;current.error='';inflight.add(id);controls();
    const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),30000);
    try{
      const response=await fetch('api.php?action=post_trade_mental',{method:'POST',credentials:'same-origin',cache:'no-store',signal:controller.signal,headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-Token':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify(payload)});
      let result;try{result=await response.json();}catch{throw new Error('本地服务未返回有效数据，请确认 PHP 和数据库正在运行。');}
      if(!response.ok||result.ok!==true)throw new Error(result.message||'交易后感受未保存，请重试。');
      const trade=result.trade;if(Number(trade?.id)!==id||!Object.hasOwn(trade,'post_trade_emotion')||!Object.hasOwn(trade,'post_trade_notes'))throw new Error('交易后感受返回记录不一致，请重新读取。');
      drafts.set(id,{emotion:allowed.has(trade.post_trade_emotion)?trade.post_trade_emotion:'',notes:String(trade.post_trade_notes??''),dirty:false,saved:true,error:''});
      window.dispatchEvent(new CustomEvent('journal-post-trade-mental-saved',{detail:{trade}}));
    }catch(error){current.error=error.name==='AbortError'?'请求超时，请重新读取确认结果，避免重复提交。':error instanceof TypeError?'无法连接本地服务器，请确认 PHP 与 MySQL 服务正在运行。':error.message;current.dirty=true;drafts.set(id,current);}
    finally{clearTimeout(timer);inflight.delete(id);if(activeId===id)render();}
  });
  window.addEventListener('journal-language-changed',render);
  controls();
  window.dispatchEvent(new CustomEvent('journal-trade-detail-request'));
})();
