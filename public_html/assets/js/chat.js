(() => {
  'use strict';
  const launch = document.querySelector('#chat-launch');
  if (!launch || window.BagheriChat) return;
  const dialog = document.createElement('dialog');
  dialog.className = 'clinic-chat'; dialog.setAttribute('aria-labelledby', 'chat-title');
  dialog.innerHTML = '<div class="chat-head"><div class="chat-avatar" aria-hidden="true">✦</div><div><h2 id="chat-title">دستیار کلینیک باقری</h2><small>راهنمای هوش مصنوعی · خدمات و نوبت‌دهی</small></div><button class="chat-close" type="button" aria-label="بستن گفت‌وگو">×</button></div><div class="chat-tools"><span>رزرو با تأیید شما ثبت می‌شود</span><a href="#booking" class="chat-booking-link">فرم رزرو نوبت ↗</a></div><div class="chat-messages" role="log" aria-live="polite" aria-relevant="additions" aria-label="پیام‌های گفت‌وگو"></div><div class="chat-typing" role="status" hidden>دستیار در حال پاسخ‌گویی است…</div><div class="chat-chips" aria-label="پرسش‌های پیشنهادی"></div><div class="chat-compose"><form><label class="sr-only" for="chat-input">پیام شما</label><textarea id="chat-input" maxlength="1000" rows="1" placeholder="پیامتان را بنویسید…" required></textarea><button type="submit">ارسال</button></form><details class="chat-privacy"><summary>حریم خصوصی و راهنمای دستیار</summary><p></p></details></div>';
  document.body.append(dialog);
  const messages = dialog.querySelector('.chat-messages');
  const typing = dialog.querySelector('.chat-typing');
  const form = dialog.querySelector('form');
  const input = dialog.querySelector('textarea');
  const submit = form.querySelector('button');
  let busy = false;
  let activeCard = null;
  dialog.querySelector('.chat-privacy p').textContent = launch.dataset.storeText === '1'
    ? 'پیام به سرویس دستیار ارسال و برای مدت محدود ذخیره می‌شود. اطلاعات حساس درمانی ننویسید. رزرو فقط با تأیید شما ثبت می‌شود.'
    : 'پیام برای پاسخ‌گویی به سرویس دستیار ارسال و موقتاً در نشست نگهداری می‌شود؛ متن در گزارش سایت ذخیره نمی‌شود. اطلاعات حساس درمانی ننویسید. رزرو فقط با تأیید شما ثبت می‌شود.';
  const scroll = () => { messages.scrollTop = messages.scrollHeight; };
  function message(text, type = '') {
    const el = document.createElement('div'); el.className = 'chat-message ' + type; el.textContent = text; messages.append(el); scroll(); return el;
  }
  function setBusy(value) { busy = value; typing.hidden = !value; submit.disabled = value; input.disabled = value; messages.setAttribute('aria-busy', String(value)); }
  async function request(payload) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 25000);
    try {
      const res = await fetch('api/chat.php', { method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json',Accept:'application/json'}, signal:controller.signal, body:JSON.stringify({ csrf:launch.dataset.csrf, website:'', ...payload }) });
      const data = await res.json();
      if (!res.ok || !data.ok) { const error=Error(data.error || 'پاسخ دریافت نشد. کمی بعد دوباره تلاش کنید.');error.data=data;throw error; }
      return data;
    } catch (error) {
      if (error.name === 'AbortError') throw Error('پاسخ کمی طول کشید. دوباره تلاش کنید یا از فرم رزرو استفاده کنید.');
      throw error;
    } finally { clearTimeout(timer); }
  }
  function details(container, rows) {
    const dl = document.createElement('dl');
    rows.forEach(([label,value]) => { const dt=document.createElement('dt');const dd=document.createElement('dd');dt.textContent=label;dd.textContent=value || '';dl.append(dt,dd); });
    container.append(dl);
  }
  function proposal(card) {
    if (activeCard) activeCard.remove();
    const el=document.createElement('div'); el.className='chat-card'; activeCard=el;
    const title=document.createElement('h3');title.textContent='بررسی و تأیید نوبت';el.append(title);
    const pending=document.createElement('span');pending.className='chat-card-tag';pending.textContent='هنوز ثبت نشده';el.append(pending);
    details(el,[['نام',card.name],['موبایل',card.phone_fa],['خدمت',card.service],['تاریخ',card.date_fa],['ساعت',card.time_fa]]);
    const next=document.createElement('p');next.className='chat-next-step';next.textContent=card.day_request ? 'بعد از ثبت، منشی برای هماهنگی ساعت با شما تماس می‌گیرد. نوبت پس از تأیید کلینیک قطعی است.' : 'پس از ثبت درخواست، کلینیک نوبت را بررسی و تأیید می‌کند.';el.append(next);
    const actions=document.createElement('div');actions.className='chat-card-actions';
    const confirm=document.createElement('button');confirm.type='button';confirm.textContent='تأیید و ثبت نوبت';
    const edit=document.createElement('button');edit.type='button';edit.className='chat-edit';edit.textContent='ویرایش';actions.append(confirm,edit);el.append(actions);messages.append(el);
    confirm.onclick=async()=>{
      if(busy)return;setBusy(true);confirm.disabled=edit.disabled=true;
      try {
        let data;
        try { data=await request({operation:'confirm',proposal_token:card.token}); }
        catch(error) {
          if(!error.data || !error.data.otp_required || !window.BagheriPatient) throw error;
          dialog.close();
          const verified=await window.BagheriPatient.requireVerification(error.data.mobile || card.phone);
          dialog.showModal();
          if(!verified) return;
          // Verification opens access; the patient explicitly confirms the card again.
          if(activeCard===el) message('شماره تأیید شد. اطلاعات کارت را بررسی و دوباره «تأیید و ثبت نوبت» را بزنید.');
          else message('شماره تأیید شد. پس از تغییر حساب، درخواست نوبت تازه‌ای با همین شماره بنویسید.');
          return;
        }
        el.remove();activeCard=null;render(data);
      }
      catch(error){message(error.message,'error');confirm.disabled=edit.disabled=false;}
      finally{setBusy(false);if(activeCard===el){confirm.disabled=edit.disabled=false;confirm.focus();}else if(dialog.open)input.focus();scroll();}
    };
    edit.onclick=async()=>{
      if(busy)return;setBusy(true);
      try{const data=await request({operation:'edit'});el.remove();activeCard=null;render(data);input.focus();}
      catch(error){message(error.message,'error');}finally{setBusy(false);input.focus();}
    };
    scroll();
  }
  function render(data) {
    if(data.reply)message(data.reply);
    if(data.availability){const a=data.availability;if(a.date_fa)message(a.date_fa+'\n'+(a.day_request ? (a.day_available ? 'این روز قابل درخواست است؛ ساعت را منشی هماهنگ می‌کند.' : 'این روز برای درخواست باز نیست.') : (a.slots_fa.length?a.slots_fa.join('، '):'ساعت آزادی باقی نمانده است.')));}
    if(data.proposal)proposal(data.proposal);
    if(data.appointment){const a=data.appointment;const el=document.createElement('div');el.className='chat-card chat-card-success';const title=document.createElement('h3');title.textContent='درخواست شما ثبت شد';el.append(title);details(el,[['پیگیری',window.BagheriJalali.toFa(a.id)],['نام',a.name],['خدمت',a.service],['تاریخ',a.date_fa],['ساعت',a.time_fa],['وضعیت',a.status_fa]]);const next=document.createElement('p');next.className='chat-next-step';next.textContent=a.day_request?'منشی برای تعیین ساعت و تأیید نهایی با شما تماس می‌گیرد.':'درخواست منتظر بررسی و تأیید کلینیک است.';el.append(next);messages.append(el);scroll();document.dispatchEvent(new CustomEvent('bagheri:appointment-changed'));}
  }
  async function send(text, retry=false) {
    if(busy || !text.trim())return;
    if(activeCard){message('برای تغییر اطلاعات، ابتدا دکمهٔ ویرایش کارت را بزنید.');return;}
    if(!retry)message(text,'user');input.value='';setBusy(true);
    try{render(await request({message:text}));}
    catch(error){const el=message(error.message || 'ارتباط برقرار نشد. دوباره تلاش کنید.','error');const retryButton=document.createElement('button');retryButton.className='chat-retry';retryButton.type='button';retryButton.textContent='تلاش دوباره';retryButton.onclick=()=>{retryButton.remove();send(text,true);};el.append(document.createElement('br'),retryButton);}
    finally{setBusy(false);scroll();}
  }
  form.onsubmit=(event)=>{event.preventDefault();send(input.value);};
  input.onkeydown=(event)=>{if(event.key==='Enter'&&!event.shiftKey&&!event.isComposing){event.preventDefault();form.requestSubmit();}};
  ['ساعت کاری','نشانی کلینیک','خدمات','رزرو نوبت'].forEach(text=>{const b=document.createElement('button');b.type='button';b.className='chat-chip';b.textContent=text;b.onclick=()=>send(text);dialog.querySelector('.chat-chips').append(b);});
  const welcome=document.createElement('div');welcome.className='chat-introduction';const welcomeTitle=document.createElement('h3');welcomeTitle.textContent='سلام، خوش آمدید';const welcomeText=document.createElement('p');welcomeText.textContent='من دستیار هوش مصنوعی کلینیک هستم. برای آشنایی با خدمات یا درخواست نوبت کمکتان می‌کنم. از کجا شروع کنیم؟';welcome.append(welcomeTitle,welcomeText);messages.append(welcome);
  dialog.querySelector('.chat-close').onclick=()=>dialog.close();
  dialog.querySelector('.chat-booking-link').onclick=()=>dialog.close();
  const fit=()=>{if(window.visualViewport)dialog.style.setProperty('--chat-height',window.visualViewport.height+'px');};
  if(window.visualViewport)window.visualViewport.addEventListener('resize',fit);
  window.BagheriChat={open(){dialog.showModal();fit();}};
  document.addEventListener('bagheri:patient-changed',(event)=>{
    if(event.detail.patient && !event.detail.changedAccount)return;
    messages.replaceChildren();activeCard=null;
    message('برای رزرو یا مشاهده نوبت‌های خود با شماره موبایل وارد شوید.');
  });
})();
