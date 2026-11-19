<form id="postTradeMentalForm" class="post-trade-mental post-trade-mental-detail" aria-labelledby="postTradeMentalTitle">
  <div class="post-mental-heading"><div><p class="eyebrow">AFTER THE TRADE</p><h3 id="postTradeMentalTitle">交易后心理状态</h3></div><span id="postTradeMentalSaved" class="mini-label" role="status" aria-live="polite">未记录</span></div>
  <p class="post-mental-intro">记录离场后的真实感受，帮助下次开仓前复盘。此处不影响执行评分。</p>
  <label class="field"><span>离场后的主要感受</span><select id="detailPostTradeEmotion" name="post_trade_emotion"><option value="">未记录</option><option value="CALM">平静接受</option><option value="RELIEVED">释然放松</option><option value="FRUSTRATED">懊恼不甘</option><option value="REGRET">后悔操作</option><option value="OVERCONFIDENT">兴奋想继续</option><option value="ANXIOUS">焦虑不安</option><option value="TIRED">疲惫</option></select></label>
  <label class="field"><span>交易后的感受与下一步</span><textarea id="detailPostTradeNotes" name="post_trade_notes" rows="3" maxlength="4000" placeholder="例如：保本离场后有些不甘，先离开屏幕，等下一次符合模型的机会。"></textarea></label>
  <div id="postTradeMentalPrivacy" class="notes-privacy" hidden><small>笔记中的货币金额已隐藏，保存时保留原文。</small><button id="rewritePostTradeMental" class="text-button" type="button">以 R 重写感受</button></div>
  <div id="postTradeMentalError" class="form-error" role="alert" hidden></div>
  <div class="post-mental-actions"><small>独立保存，不会重新调用 AI 或改变 R 结果。</small><button id="postTradeMentalSave" class="button button-primary" type="submit">保存交易后感受</button></div>
</form>
