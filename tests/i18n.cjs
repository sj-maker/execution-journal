'use strict';

const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const assert=require('node:assert/strict');

// These are DOM unit tests, not browser automation. The real i18n script runs
// against a minimal text/attribute tree so form data can be checked unchanged.
class Element {
  constructor(tag,id='',parent=null){this.tagName=tag;this.id=id;this.parentElement=parent;this.attributes={};this.listeners={};this.value='';}
  hasAttribute(name){return name in this.attributes;}
  getAttribute(name){return this.attributes[name]??null;}
  setAttribute(name,value){this.attributes[name]=String(value);}
  closest(selector){
    if(selector.split(',').some(part=>part===this.tagName.toLowerCase()))return this;
    if(this.id&&selector.includes('#'+this.id))return this;
    if(this.hasAttribute('data-i18n-skip')&&selector.includes('[data-i18n-skip]'))return this;
    return this.parentElement?.closest(selector)||null;
  }
  addEventListener(name,listener){this.listeners[name]=listener;}
  querySelectorAll(){return fields;}
}
const body=new Element('body');
const nav=new Element('a','nav',body);
const model=new Element('strong','detailModelName',body);
model.setAttribute('data-i18n-skip','');
const criterion=new Element('strong','',body);
criterion.setAttribute('data-i18n-skip','');
const notes=new Element('input','notes',body);
notes.value='执行总览';
notes.setAttribute('placeholder','搜索品种或笔记');
notes.setAttribute('aria-label','交易画廊');
const languageSelect=new Element('select','languageSelect',body);
const mentalOption=new Element('option','',body);
mentalOption.setAttribute('value','冷静专注');
mentalOption.value='冷静专注';
const implicitOption=new Element('option','',body);
const title=new Element('title');
const fields=[notes];
const node=(parent,nodeValue)=>({parentElement:parent,nodeValue});
const navText=node(nav,'执行总览');
const modelText=node(model,'执行总览');
const criterionText=node(criterion,'交易画廊');
const optionText=node(mentalOption,'冷静专注');
const implicitOptionText=node(implicitOption,'冷静执行');
const inputText=node(notes,'执行总览');
const nodes=[navText,modelText,criterionText,optionText,implicitOptionText,inputText];
title.firstChild=node(title,'执行总览 · 执行力');
let preferences={language:'en',density:'compact',defaultPeriod:'week',default_1r_risk:150};
const storage=new Map();
const events=[];
const context={
  window:{
    JournalPreferences:{read:()=>preferences,write:value=>{preferences=value;}},
    dispatchEvent:event=>events.push(event),addEventListener:()=>{},
  },
  localStorage:{getItem:key=>storage.get(key)||null,setItem:(key,value)=>storage.set(key,value)},
  document:{
    body,readyState:'complete',documentElement:{dataset:{}},
    createTreeWalker:()=>{let index=0;return{nextNode:()=>nodes[index++]||null};},
    querySelector:selector=>selector==='title'?title:null,
    getElementById:id=>id==='languageSelect'?languageSelect:null,
  },
  NodeFilter:{SHOW_TEXT:4},MutationObserver:class{disconnect(){}observe(){}},
  requestAnimationFrame:callback=>callback(),
  CustomEvent:class{constructor(type,options){this.type=type;this.detail=options.detail;}},
};
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(__dirname,'../assets/i18n.js'),'utf8'),context);
const i18n=context.window.JournalI18n;

assert.equal(i18n.getLanguage(),'en');
assert.equal(navText.nodeValue,'Dashboard');
assert.equal(modelText.nodeValue,'执行总览','Stored model names must not be translated');
assert.equal(criterionText.nodeValue,'交易画廊','User criteria must not be translated');
assert.equal(notes.value,'执行总览','Input values must not be translated');
assert.equal(inputText.nodeValue,'执行总览');
assert.equal(notes.getAttribute('placeholder'),'Search symbols or notes');
assert.equal(notes.getAttribute('aria-label'),'Trade Gallery');
assert.equal(mentalOption.getAttribute('value'),'冷静专注');
assert.equal(mentalOption.value,'冷静专注','The saved enum stays canonical');
assert.equal(optionText.nodeValue,'Calm and focused');
assert.equal(implicitOptionText.nodeValue,'冷静执行','Do not change implicit option values through their labels');
assert.equal(title.firstChild.nodeValue,'Dashboard · Execution Journal');

i18n.setLanguage('zh-CN');
assert.equal(navText.nodeValue,'执行总览');
assert.equal(notes.getAttribute('placeholder'),'搜索品种或笔记');
assert.equal(optionText.nodeValue,'冷静专注');
assert.equal(title.firstChild.nodeValue,'执行总览 · 执行力');
i18n.setLanguage('en');
navText.nodeValue='交易画廊'; // The application replaced a dynamic UI message.
i18n.refresh();
assert.equal(navText.nodeValue,'Trade Gallery');
i18n.setLanguage('zh-CN');
assert.equal(navText.nodeValue,'交易画廊','Restore the newest source, not an older cached label');
i18n.setLanguage('en');
assert.equal(i18n.t('待复盘 (3)'),'Pending audit (3)');
assert.equal(i18n.t('📋 共有 2 笔导入订单待补充截图与 SOP 复盘 · 前往处理'),'📋 2 imported trades need charts and SOP reviews · Review now');
assert.equal(i18n.t('my unrecognized strategy'),'my unrecognized strategy');
assert.equal(preferences.density,'compact');
assert.equal(preferences.defaultPeriod,'week');
assert.equal(preferences.default_1r_risk,150);
assert.equal(languageSelect.value,'en');
assert.equal(storage.get('execution-journal:language:v1'),'en');
assert(events.some(event=>event.type==='journal-language-changed'));
console.log('PASS: i18n live labels/attributes/title, original restoration, dynamic updates, preserved models/criteria/form enums, templates and merged language persistence.');
