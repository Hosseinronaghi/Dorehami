(() => {
  const root = document.getElementById('privateChat');
  if (!root) return;

  const other = Number(root.dataset.user);
  const box = document.getElementById('privateMessages');
  const input = document.getElementById('privateInput');
  const form = document.getElementById('privateChatForm');
  const blockButton = document.getElementById('blockUserButton');
  const stickerToggle = document.getElementById('privateStickerToggle');
  const stickerPicker = document.getElementById('privateStickerPicker');
  let after = 0;
  let blocked = false;
  let blockedMe = false;
  let polling = false;

  const avatarUrl = (message) => window.opgAvatarUrl
    ? window.opgAvatarUrl(message.avatar_path)
    : `${OPG.baseUrl}/assets/avatars/default.svg`;

  const stickerHtml = (message) => {
    const match = String(message || '').match(/^\[\[sticker:([a-z0-9_-]+)\]\]$/i);
    const safe = ['clap','fire','win','laugh','wow','think','heart','gg','oops','go','turn','trophy'];
    return match && safe.includes(match[1])
      ? `<img class="chat-sticker" src="${OPG.baseUrl}/assets/stickers/${match[1]}.svg" alt="استیکر">`
      : null;
  };

  function updateBlockUi() {
    if (blockButton) {
      blockButton.textContent = blocked ? 'رفع مسدودی' : 'مسدود کردن';
      blockButton.classList.toggle('btn-soft', blocked);
      blockButton.classList.toggle('btn-danger-outline', !blocked);
    }
    if (input) input.disabled = blocked || blockedMe;
    const submit = form?.querySelector('button');
    if (submit) submit.disabled = blocked || blockedMe;
  }

  async function poll() {
    if (polling || document.hidden) return;
    polling = true;
    try {
      const data = await apiFetch(`api/private_chat.php?user=${other}&after=${after}`);
      blocked = Boolean(data.blocked_by_me);
      blockedMe = Boolean(data.blocked_me);
      updateBlockUi();
      for (const message of data.messages) {
        after = Math.max(after, Number(message.id));
        const body = stickerHtml(message.message) || `<p>${escapeHtml(message.message)}</p>`;
        const mine = Number(message.sender_user_id) === Number(OPG.userId) ? 'mine' : '';
        const time = new Date(String(message.created_at).replace(' ', 'T')).toLocaleTimeString('fa-IR', {hour:'2-digit', minute:'2-digit'});
        box.insertAdjacentHTML('beforeend', `<div class="private-message ${mine}"><img class="avatar avatar-xs" src="${escapeHtml(avatarUrl(message))}" alt=""><div>${body}<time>${escapeHtml(time)}</time></div></div>`);
      }
      if (data.messages.length) box.scrollTop = box.scrollHeight;
    } catch (error) {
      if (!blocked && !blockedMe) console.warn(error);
    } finally {
      polling = false;
    }
  }

  async function send(message) {
    if (!message || blocked || blockedMe) return;
    await apiFetch('api/private_chat.php', {method:'POST', body:{action:'send', receiver:other, message}});
    await poll();
  }

  form?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const message = input.value.trim();
    if (!message) return;
    try {
      await send(message);
      input.value = '';
    } catch (error) {
      toast(error.message, 'error');
    }
  });

  stickerToggle?.addEventListener('click', () => {
    const open = stickerPicker.hidden;
    stickerPicker.hidden = !open;
    stickerToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  stickerPicker?.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-sticker]');
    if (!button) return;
    try {
      await send(`[[sticker:${button.dataset.sticker}]]`);
      stickerPicker.hidden = true;
      stickerToggle?.setAttribute('aria-expanded', 'false');
    } catch (error) {
      toast(error.message, 'error');
    }
  });

  blockButton?.addEventListener('click', async () => {
    try {
      const data = await apiFetch('api/private_chat.php', {method:'POST', body:{action:blocked?'unblock':'block', target:other}});
      if (data.friendship_ended) {
        toast('مسدودی برداشته شد؛ برای گفت‌وگوی دوباره درخواست دوستی بفرستید.', 'success');
        window.setTimeout(() => { window.location.href = `${OPG.baseUrl}/friends.php`; }, 700);
        return;
      }
      blocked = true;
      after = 0;
      box.innerHTML = '';
      updateBlockUi();
      toast('کاربر مسدود شد', 'success');
      poll();
    } catch (error) {
      toast(error.message, 'error');
    }
  });

  poll();
  const timer = window.setInterval(poll, 3000);
  window.addEventListener('pagehide', () => window.clearInterval(timer), {once:true});
})();
