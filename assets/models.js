'use strict';

(() => {
  const $ = id => document.getElementById(id);
  if (!$('setupModelCards')) return;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const state = {models:[], rules:[], photos:[], readingPhotos:false, photoSequence:0, editing:null, saving:false, loadSequence:0, pendingArchive:new Set(), lastFocus:null, readonly:false};
  const violations = [['NONE','仅按权重评分'],['FOMO_CHASE','未满足时同时判定 FOMO 追单'],['EARLY_BE_PANIC','未满足时同时判定过早移保本']];
  const make = (tag, cls, text) => { const el=document.createElement(tag);if(cls)el.className=cls;if(text!==undefined)el.textContent=window.JournalPreferences.maskDollarAmounts(text);return el; };
  const active = model => Number(model.is_active) === 1;
  const ruleId = () => 'rule_' + (typeof crypto.randomUUID === 'function' ? crypto.randomUUID().replace(/-/g,'') : Array.from(crypto.getRandomValues(new Uint8Array(12)),v=>v.toString(16).padStart(2,'0')).join(''));
  const blankRule = weight => ({id:ruleId(),label:'',description:'',weight,violation:'NONE'});

  async function request(action, body) {
    const multipart=body instanceof FormData;
    const controller=new AbortController();const timeout=setTimeout(()=>controller.abort(),multipart?60000:20000);
    try {
      const response=await fetch('api.php?action='+action,{method:body?'POST':'GET',headers:body?{...(!multipart?{'Content-Type':'application/json'}:{}),'X-CSRF-Token':csrf,Accept:'application/json'}:{Accept:'application/json'},credentials:'same-origin',cache:'no-store',signal:controller.signal,...(body?{body:multipart?body:JSON.stringify(body)}:{})});
      let data;try{data=await response.json();}catch{throw new Error('服务器未返回有效数据，请确认 PHP 和数据库正在运行。');}
      if(!response.ok||data.ok!==true){const error=new Error(data.message||'模型操作未完成，请稍后再试。');error.status=response.status;throw error;}
      return data;
    } catch(error) {
      if(error.name==='AbortError')throw new Error('读取或保存模型超时，请重新读取列表确认结果，避免重复创建。');
      if(error instanceof TypeError)throw new Error('无法连接本地服务，请确认 PHP 与 MySQL 正在运行。');
      throw error;
    } finally{clearTimeout(timeout);}
  }

  async function loadModels() {
    const sequence=++state.loadSequence;$('reloadSetupModels').disabled=true;
    $('modelLibraryError').hidden=true;
    try {
      const data=await request('models');
      if(!Array.isArray(data.models))throw new Error('模型库数据格式不正确，请检查服务端状态。');
      if(sequence!==state.loadSequence)return;
      state.models=data.models;renderModels();return data.models;
    } catch(error) {
      if(sequence===state.loadSequence){$('modelLibraryError').textContent=error.message;$('modelLibraryError').hidden=false;$('modelLibraryStatus').textContent='模型库暂未就绪，点击“重新读取”重试。';}
      throw error;
    } finally{if(sequence===state.loadSequence)$('reloadSetupModels').disabled=false;}
  }

  function renderModels() {
    const query=$('setupModelSearch').value.trim().toLowerCase();
    const list=state.models.filter(model=>($('setupModelFilter').value==='all'||active(model))&&(!query||`${model.name} ${model.description||''}`.toLowerCase().includes(query)));
    const activeCount=state.models.filter(active).length;
    $('setupModelCount').textContent=String(activeCount);
    $('modelLibraryStatus').textContent=`${activeCount} 个可用模型 · ${state.models.length-activeCount} 个已归档${list.length!==activeCount?' · 当前显示 '+list.length+' 个':''}`;
    if(!list.length){
      const empty=make('div','setup-library-empty');empty.append(make('span','setup-empty-symbol','◇'),make('h3','',state.models.length?'没有符合条件的模型':'先保存你的第一个 Setup'),make('p','',state.models.length?'调整搜索或状态筛选，或者创建新的模型。':'从一个名称开始，例如 S1 或 Model 2，再添加你自己的评估标准。'));
      const create=make('button','button button-primary','＋ 创建模型');create.type='button';create.addEventListener('click',()=>openEditor());empty.append(create);$('setupModelCards').replaceChildren(empty);return;
    }
    $('setupModelCards').replaceChildren(...list.map(model=>{
      const card=make('article','setup-model-card'+(active(model)?'':' archived'));
      const heading=make('div','setup-model-card-heading');heading.append(make('span','setup-model-glyph',String(model.name||'M').slice(0,2).toUpperCase()));
      const names=make('div','setup-model-card-name');names.append(make('h3','',model.name),make('span','',`版本 ${model.version}`));heading.append(names,make('span','setup-model-status '+(active(model)?'active':'archived'),active(model)?'可用':'已归档'));
      const description=make('p','setup-model-card-description',model.description||'尚未添加模型说明；按下方评估标准核查。');
      const rules=Array.isArray(model.rules)?model.rules:[];const ruleList=make('ol','setup-model-rule-preview');rules.slice(0,3).forEach(rule=>{const item=make('li');item.append(make('span','',rule.label),make('strong','',rule.weight+' 分'));ruleList.append(item);});
      if(rules.length>3)ruleList.append(make('li','setup-rule-more',`另外 ${rules.length-3} 项标准`));
      const footer=make('div','setup-model-card-footer');footer.append(make('span','',`${rules.length} 项标准 · ${rules.reduce((sum,r)=>sum+Number(r.weight||0),0)} 分`));
      const actions=make('div','setup-model-card-actions');const edit=make('button','button button-ghost',active(model)?'编辑模型':'查看模型');edit.type='button';edit.addEventListener('click',()=>openEditor(model));actions.append(edit);
      if(active(model)){const archive=make('button','setup-archive-button',state.pendingArchive.has(model.id)?'正在归档…':'归档');archive.type='button';archive.disabled=state.pendingArchive.has(model.id);archive.title='保留模型和历史交易快照，停止用于新的交易';archive.setAttribute('aria-label',`归档模型 ${model.name}`);archive.addEventListener('click',()=>archiveModel(model));actions.append(archive);}
      const examples=make('div');window.JournalModelExamples?.render(examples,model.reference_images,{cover:true,title:model.name});
      if(!model.reference_images?.length){
        examples.hidden=false;examples.className='setup-model-photo-empty';
        const placeholder=make(active(model)?'button':'div','setup-model-photo-placeholder');
        placeholder.append(make('span','setup-model-photo-symbol','▧'),make('strong','',active(model)?'＋ 添加示例图':'暂无示例图'));
        if(active(model)){placeholder.type='button';placeholder.addEventListener('click',()=>{openEditor(model);$('setupExampleRows').scrollIntoView({block:'center'});$('setupExampleFiles').focus();});}
        examples.append(placeholder);
      }
      footer.append(actions);card.append(heading,examples,description,ruleList,footer);return card;
    }));
  }

  function openEditor(model=null) {
    state.lastFocus=document.activeElement;state.editing=model;state.readonly=Boolean(model&&!active(model));
    state.photoSequence++;state.readingPhotos=false;state.photos=(model?.reference_images||[]).map(photo=>({...photo}));$('setupExampleFiles').value='';$('setupExampleEditorError').hidden=true;
    state.rules=model?(model.rules||[]).map(rule=>({...rule})):[blankRule(50),blankRule(50)];
    $('setupModelName').value=model?.name||'';$('setupModelDescription').value=model?.description||'';
    $('setupModelName').disabled=state.readonly;$('setupModelDescription').disabled=state.readonly;
    $('setupModelDialogTitle').textContent=state.readonly?'查看已归档模型':model?'编辑交易模型':'创建交易模型';
    $('setupModelVersion').textContent=model?`版本 ${model.version}${state.readonly?' · 已归档':''}`:'新模型';
    $('setupModelError').hidden=true;$('loadLatestSetupModel').hidden=true;
    $('saveSetupModel').hidden=state.readonly;$('saveSetupModel').textContent=model?'保存新版本':'保存模型';
    $('saveSetupModel').disabled=false;
    $('setupModelSaveHint').textContent=state.readonly?'此模型已停止用于新交易，历史交易的模型快照仍然保留。':model?'保存将产生新版本，已记录的交易仍使用原来的快照。':'模型版本会随每笔交易一同保存。';
    $('addSetupRule').disabled=state.readonly;$('distributeRuleWeights').disabled=state.readonly;
    renderRules();renderPhotos();
    if(!$('setupModelDialog').open)$('setupModelDialog').showModal();
    if(!state.readonly)$('setupModelName').focus();
  }

  function renderPhotos(){
    const busy=state.saving||state.readonly||state.readingPhotos;
    $('setupExampleCount').textContent=`${state.photos.length} / 4`;
    $('setupExampleEmpty').hidden=Boolean(state.photos.length);
    $('setupExampleFiles').disabled=busy||state.photos.length>=4;
    $('setupExampleUploadLabel').hidden=state.readonly;
    $('setupExampleUploadLabel').classList.toggle('is-disabled',$('setupExampleFiles').disabled);
    $('setupExampleRows').replaceChildren(...state.photos.map((photo,index)=>{
      const row=make('article','setup-example-row');const image=make('img');image.src=photo.preview||photo.path;image.alt=window.JournalPreferences.maskDollarAmounts(photo.caption||'模型示例图');
      if(photo.caption)image.setAttribute('data-i18n-skip','');row.append(image);
      const caption=make('label','field');caption.append(make('span','','示例说明（选填）'));const input=make('input');input.type='text';input.maxLength=160;input.value=window.JournalPreferences.maskDollarAmounts(photo.caption||'');input.placeholder='例如：入场前的结构与触发位置';input.disabled=busy;input.addEventListener('input',()=>{photo.caption=input.value;});input.addEventListener('blur',()=>{input.value=window.JournalPreferences.maskDollarAmounts(photo.caption||'');});caption.append(input);row.append(caption);
      const actions=make('div');actions.append(make('span','',`${index+1} / ${state.photos.length}`));
      if(photo.path){const view=make('button','button button-ghost','查看大图');view.type='button';view.disabled=state.readingPhotos||state.saving;view.addEventListener('click',()=>window.JournalModelExamples?.open([{path:photo.path,caption:photo.caption}],0,$('setupModelName').value));actions.append(view);}
      if(!state.readonly){const remove=make('button','button button-ghost','移除');remove.type='button';remove.disabled=busy;remove.addEventListener('click',()=>{state.photos.splice(index,1);renderPhotos();});actions.append(remove);}
      row.append(actions);return row;
    }));
  }

  async function addPhotos(){
    const input=$('setupExampleFiles'),files=Array.from(input.files||[]);input.value='';if(!files.length||state.saving||state.readonly||state.readingPhotos)return;
    const pending=state.photos.filter(photo=>photo.file).map(photo=>photo.file),existing=state.photos.filter(photo=>photo.path).length;
    const error=window.JournalModelExamples.validateFiles([...pending,...files],existing);
    $('setupExampleEditorError').hidden=!error;$('setupExampleEditorError').textContent=error;if(error)return;
    const sequence=state.photoSequence;state.readingPhotos=true;$('saveSetupModel').disabled=true;renderPhotos();
    try{
      const loaded=await Promise.all(files.map(file=>new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve({file,preview:reader.result,caption:''});reader.onerror=()=>reject(new Error('无法读取示例图，请重新选择图片。'));reader.readAsDataURL(file);} )));
      if(sequence!==state.photoSequence||!$('setupModelDialog').open)return;
      state.photos.push(...loaded);
    }catch(error){if(sequence===state.photoSequence){$('setupExampleEditorError').textContent=error.message;$('setupExampleEditorError').hidden=false;}}
    finally{if(sequence===state.photoSequence){state.readingPhotos=false;$('saveSetupModel').disabled=false;renderPhotos();}}
  }

  function renderRules(focusId=null) {
    $('setupRuleRows').replaceChildren(...state.rules.map((rule,index)=>{
      const row=make('section','setup-rule-row');row.dataset.ruleId=rule.id;
      const head=make('div','setup-rule-row-heading');head.append(make('strong','',`标准 ${String(index+1).padStart(2,'0')}`));
      const tools=make('div','setup-rule-tools');
      const move=(direction)=>{const next=index+direction;[state.rules[index],state.rules[next]]=[state.rules[next],state.rules[index]];renderRules(rule.id);};
      [['↑','上移',-1],['↓','下移',1]].forEach(([text,label,direction])=>{const button=make('button','setup-rule-tool',text);button.type='button';button.disabled=state.readonly||(direction<0?index===0:index===state.rules.length-1);button.setAttribute('aria-label',`${label}标准 ${index+1}`);button.addEventListener('click',()=>move(direction));tools.append(button);});
      const remove=make('button','setup-rule-tool setup-remove-rule','移除');remove.type='button';remove.disabled=state.readonly||state.rules.length===1;remove.setAttribute('aria-label',`移除标准 ${index+1}`);remove.addEventListener('click',()=>{state.rules.splice(index,1);renderRules();});tools.append(remove);head.append(tools);
      const label=make('label','field');label.append(make('span','','标准名称 *'));const labelInput=make('input');labelInput.type='text';labelInput.required=true;labelInput.maxLength=180;labelInput.value=rule.label;labelInput.placeholder='写下这项模型需要满足的条件';labelInput.disabled=state.readonly;labelInput.dataset.role='label';labelInput.addEventListener('input',()=>{rule.label=labelInput.value;});label.append(labelInput);
      const weightLabel=make('label','field setup-rule-weight');weightLabel.append(make('span','','权重（分） *'));const weight=make('input');weight.type='number';weight.min='1';weight.max='100';weight.step='1';weight.required=true;weight.value=String(rule.weight);weight.disabled=state.readonly;weight.addEventListener('input',()=>{rule.weight=weight.value;updateWeight();});weightLabel.append(weight);
      const top=make('div','setup-rule-top');top.append(label,weightLabel);
      const detail=make('label','field');detail.append(make('span','','图表证据与判定方法'));const description=make('textarea');description.rows=2;description.maxLength=1000;description.value=rule.description||'';description.placeholder='说明图上需要看见什么，以及什么情况代表不满足或无法判断。';description.disabled=state.readonly;description.addEventListener('input',()=>{rule.description=description.value;});detail.append(description);
      const violation=make('label','field setup-violation');violation.append(make('span','','未满足时的行为诊断（可选）'));const select=make('select');violations.forEach(([value,text])=>{const option=make('option','',text);option.value=value;select.append(option);});select.value=rule.violation||'NONE';select.disabled=state.readonly;select.addEventListener('change',()=>{rule.violation=select.value;});violation.append(select);
      row.append(head,top,detail,violation);return row;
    }));
    $('addSetupRule').disabled=state.readonly||state.rules.length>=12;updateWeight();
    if(focusId){const row=Array.from($('setupRuleRows').children).find(el=>el.dataset.ruleId===focusId);row?.querySelector('[data-role="label"]')?.focus();}
  }

  function updateWeight() {
    const total=state.rules.reduce((sum,rule)=>sum+(Number(rule.weight)||0),0);const valid=total===100&&state.rules.every(rule=>Number.isInteger(Number(rule.weight))&&Number(rule.weight)>=1&&Number(rule.weight)<=100);
    $('setupWeightTotal').textContent=`${total} / 100`;$('setupWeightTotal').classList.toggle('valid',valid);
    $('setupWeightHint').textContent=valid?`${state.rules.length} 项标准，权重合计正确。`:total<100?`还需分配 ${100-total} 分。`:total>100?`请减少 ${total-100} 分，合计必须为 100。`:'每项权重需要为 1–100 之间的整数。';
  }

  function closeEditor() { if(state.saving)return;$('setupModelDialog').close(); }
  async function archiveModel(model) {
    if(state.pendingArchive.has(model.id))return;state.pendingArchive.add(model.id);renderModels();
    let archived=false;
    try{await request('model_archive',{id:model.id,version:model.version});archived=true;window.dispatchEvent(new CustomEvent('setup-models-changed'));await loadModels();}
    catch(error){$('modelLibraryError').textContent=error.message;$('modelLibraryError').hidden=false;}
    finally{state.pendingArchive.delete(model.id);renderModels();if(archived)$('modelLibraryStatus').textContent=`“${model.name}”已归档，历史复盘保留。`;}
  }

  $('modelsForm').addEventListener('submit',async event=>{
    event.preventDefault();if(state.saving||state.readonly||state.readingPhotos||!event.currentTarget.reportValidity())return;
    const total=state.rules.reduce((sum,rule)=>sum+Number(rule.weight),0);
    if(total!==100){$('setupModelError').textContent='所有标准的权重必须合计为 100 分。';$('setupModelError').hidden=false;$('setupWeightTotal').scrollIntoView({block:'nearest'});return;}
    const body={name:$('setupModelName').value.trim(),description:$('setupModelDescription').value.trim(),rules:state.rules.map(rule=>({...rule,label:rule.label.trim(),description:String(rule.description||'').trim(),weight:Number(rule.weight),violation:rule.violation||'NONE'}))};
    if(state.editing){body.id=state.editing.id;body.version=state.editing.version;}
    body.reference_images=state.photos.filter(photo=>photo.path).map(photo=>({path:photo.path,caption:photo.caption||''}));
    const newPhotos=state.photos.filter(photo=>photo.file);let payload=body;
    if(newPhotos.length){
      body.new_image_captions=newPhotos.map(photo=>photo.caption||'');payload=new FormData();
      Object.entries(body).forEach(([key,value])=>payload.append(key,typeof value==='object'?JSON.stringify(value):String(value)));
      newPhotos.forEach(photo=>payload.append('model_images[]',photo.file));
    }
    state.saving=true;$('saveSetupModel').disabled=true;$('closeSetupModel').disabled=true;$('cancelSetupModel').disabled=true;$('setupModelError').hidden=true;$('saveSetupModel').textContent='正在保存…';
    renderPhotos();
    try {
      await request('model_save',payload);state.saving=false;$('setupModelDialog').close();window.dispatchEvent(new CustomEvent('setup-models-changed'));
      try{await loadModels();$('modelLibraryStatus').textContent='模型已保存，可在新建交易中选择。';}catch{$('modelLibraryStatus').textContent='模型已保存，列表刷新失败。点击“重新读取”即可，无需重复创建。';}
    } catch(error) {
      $('setupModelError').textContent=error.status===409?`${error.message} 当前编辑内容已保留；可载入最新版本后再修改。`:error.message;$('setupModelError').hidden=false;$('loadLatestSetupModel').hidden=error.status!==409||!state.editing;
    } finally {state.saving=false;$('saveSetupModel').disabled=false;$('closeSetupModel').disabled=false;$('cancelSetupModel').disabled=false;$('saveSetupModel').textContent=state.editing?'保存新版本':'保存模型';renderPhotos();}
  });
  $('createSetupModel').addEventListener('click',()=>openEditor());
  $('closeSetupModel').addEventListener('click',closeEditor);$('cancelSetupModel').addEventListener('click',closeEditor);
  $('setupModelDialog').addEventListener('cancel',event=>{if(state.saving)event.preventDefault();});
  $('setupModelDialog').addEventListener('close',()=>{state.photoSequence++;state.readingPhotos=false;state.photos=[];$('setupExampleFiles').value='';if(state.lastFocus?.isConnected)state.lastFocus.focus();});
  $('setupExampleFiles').addEventListener('change',addPhotos);
  $('setupModelDialog').addEventListener('click',event=>{if(event.target!==$('setupModelDialog'))return;const rect=event.target.getBoundingClientRect();if(event.clientX<rect.left||event.clientX>rect.right||event.clientY<rect.top||event.clientY>rect.bottom)closeEditor();});
  $('addSetupRule').addEventListener('click',()=>{if(state.rules.length>=12||state.readonly)return;const rule=blankRule(1);state.rules.push(rule);renderRules(rule.id);});
  $('distributeRuleWeights').addEventListener('click',()=>{if(state.readonly)return;const base=Math.floor(100/state.rules.length),extra=100%state.rules.length;state.rules.forEach((rule,index)=>rule.weight=base+(index<extra?1:0));renderRules();});
  $('setupModelSearch').addEventListener('input',renderModels);$('setupModelFilter').addEventListener('change',renderModels);
  $('reloadSetupModels').addEventListener('click',()=>loadModels().catch(()=>{}));
  $('loadLatestSetupModel').addEventListener('click',async()=>{const id=state.editing?.id;if(!id)return;$('loadLatestSetupModel').disabled=true;try{await loadModels();const latest=state.models.find(model=>String(model.id)===String(id));if(latest)openEditor(latest);else throw new Error('该模型已不存在，请关闭后重新读取列表。');}catch(error){$('setupModelError').textContent=error.message;$('setupModelError').hidden=false;}finally{$('loadLatestSetupModel').disabled=false;}});
  loadModels().catch(()=>{});
})();
