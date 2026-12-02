'use strict';
(() => {
  const $=id=>document.getElementById(id),viewer=$('setupExampleViewer');
  const mask=value=>window.JournalPreferences?.maskDollarAmounts(String(value??''))??String(value??'');
  const path=value=>typeof value==='string'&&/^uploads\/[A-Za-z0-9_-]+\.png$/.test(value)?value:null;
  const clean=images=>Array.isArray(images)?images.filter(image=>image&&path(image.path)).slice(0,4):[];
  const make=(tag,cls,text)=>{const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=mask(text);return node;};
  let current=[],position=0,lastFocus=null;
  function show(){
    const item=current[position];if(!item)return;
    $('setupExampleFullImage').src=item.path;$('setupExampleFullImage').alt=mask(item.caption||'模型示例图');
    $('setupExampleFullImage').toggleAttribute('data-i18n-skip',Boolean(item.caption));
    $('setupExampleFullImage').hidden=false;$('setupExampleImageError').hidden=true;
    $('setupExampleViewerCaption').textContent=mask(item.caption||'模型示例图');
    $('setupExampleViewerCaption').toggleAttribute('data-i18n-skip',Boolean(item.caption));
    $('setupExampleViewerCount').textContent=`${position+1} / ${current.length}`;
    $('setupExamplePrevious').disabled=position===0;$('setupExampleNext').disabled=position===current.length-1;
    $('setupExampleOriginal').href=item.path;
  }
  function open(images,index=0,title=''){
    if(!viewer)return;current=clean(images);if(!current.length)return;
    position=Math.max(0,Math.min(current.length-1,index));lastFocus=document.activeElement;
    $('setupExampleViewerModel').textContent=mask(title);show();
    if(!viewer.open)viewer.showModal();document.body.classList.add('modal-open');$('closeSetupExampleViewer').focus();
  }
  function render(target,images,options={}){
    if(!target)return;const items=clean(images);target.replaceChildren();target.hidden=!items.length;if(!items.length)return;
    target.className='model-example-gallery'+(options.cover?' is-cover':'');
    (options.cover?items.slice(0,1):items).forEach((item,index)=>{
      const figure=make('figure','model-example-item'),button=make('button','model-example-image');button.type='button';button.setAttribute('aria-label','放大查看模型示例图');
      const img=make('img');img.src=item.path;img.alt=mask(item.caption||'模型示例图');img.loading='lazy';img.decoding='async';
      if(item.caption)img.setAttribute('data-i18n-skip','');
      const fallback=make('span','model-example-unavailable','示例图暂时无法读取');fallback.hidden=true;
      img.addEventListener('error',()=>{img.hidden=true;fallback.hidden=false;});
      button.append(img,fallback,make('span','model-example-enlarge','⛶'));button.addEventListener('click',()=>open(items,index,options.title));figure.append(button);
      if(item.caption){const caption=make('figcaption','',item.caption);caption.setAttribute('data-i18n-skip','');figure.append(caption);}
      if(options.cover){const label=make('button','model-example-count','查看示例图');label.type='button';label.append(make('span','',`${items.length}`));label.addEventListener('click',()=>open(items,0,options.title));figure.append(label);}
      target.append(figure);
    });
  }
  function validateFiles(files,existing=0){
    if(files.length+existing>4)return '每个模型最多保存 4 张示例图。';
    if(files.some(file=>!['image/png','image/jpeg','image/webp'].includes(file.type)))return '请上传 PNG、JPEG 或 WebP 示例图。';
    if(files.some(file=>!file.size)||files.reduce((sum,file)=>sum+file.size,0)>12*1024*1024)return '本次上传的示例图合计不能超过 12 MB。';
    return '';
  }
  if(viewer){
    $('closeSetupExampleViewer').addEventListener('click',()=>viewer.close());
    $('setupExamplePrevious').addEventListener('click',()=>{if(position>0){position--;show();}});
    $('setupExampleNext').addEventListener('click',()=>{if(position<current.length-1){position++;show();}});
    $('setupExampleFullImage').addEventListener('error',()=>{$('setupExampleFullImage').hidden=true;$('setupExampleImageError').hidden=false;});
    viewer.addEventListener('keydown',event=>{if(event.key==='ArrowLeft'&&position>0){event.preventDefault();position--;show();}if(event.key==='ArrowRight'&&position<current.length-1){event.preventDefault();position++;show();}});
    viewer.addEventListener('click',event=>{if(event.target!==viewer)return;const r=viewer.getBoundingClientRect();if(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom)viewer.close();});
    viewer.addEventListener('close',()=>{current=[];$('setupExampleFullImage').removeAttribute('src');if(!document.querySelector('dialog[open]'))document.body.classList.remove('modal-open');if(lastFocus?.isConnected)lastFocus.focus();});
  }
  window.JournalModelExamples={render,open,path,validateFiles};
})();
