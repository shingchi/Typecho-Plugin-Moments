/**
 * HTML 转义
 *
 * 用于 HTML 文本和属性值。
 */
const escapeHtml = (value) => {
  const entities = {
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
  };

  return String(value ?? '').replace(/[&<>"']/g, (char) => {
    return entities[char];
  });
};

/**
 * 校验 URL
 *
 * 只允许 HTTP 和 HTTPS 协议。
 */
const getSafeUrl = (value) => {
  if (typeof value !== 'string' || !value.trim()) {
    return '';
  }

  try {
    const url = new URL(value, window.location.origin);

    if (!['http:', 'https:'].includes(url.protocol)) {
      return '';
    }

    return url.href;
  } catch {
    return '';
  }
};

/**
 * 生成网易云音乐播放器 HTML 代码
 *
 * @param {number} type - 音乐类型
 * @param {string} id - 音乐 ID
 * @param {Object} config - 配置对象
 * @returns {string} 生成的 HTML 代码
 */
export const generateNeteaseMusicBox = (type, id, config = {}) => {
  const height = config.smallMode ? 52 : 86;
  const pHeight = height - 20;
  const width = config.autoWidth
    ? '100%'
    : config.smallMode
      ? 298
      : 330;

  return `
    <div class="netease-music">
      <iframe
        src="//music.163.com/outchain/player?type=${type}&id=${encodeURIComponent(String(id))}&auto=0&height=${pHeight}"
        frameborder="no"
        border="0"
        marginwidth="0"
        marginheight="0"
        width="${width}"
        height="${height}"
        loading="lazy"
        title="网易云音乐播放器"
        referrerpolicy="no-referrer">
      </iframe>
    </div>
  `;
};

/**
 * 生成哔哩哔哩视频播放器 HTML 代码
 *
 * @param {string} id - 视频 ID
 * @returns {string} 生成的 HTML 代码
 */
export const generateBilibiliVideoBox = (id) => {
  return `
    <div class="bilibili-video">
      <iframe
        class="bilibili-video-iframe"
        src="//www.bilibili.com/blackboard/html5mobileplayer.html?bvid=${encodeURIComponent(String(id))}&as_wide=1&high_quality=1&danmaku=0"
        scrolling="no"
        border="0"
        frameborder="no"
        framespacing="0"
        allowfullscreen="true"
        loading="lazy"
        title="哔哩哔哩视频播放器">
      </iframe>
    </div>
  `;
};

/**
 * 生成豆瓣卡片 HTML 代码
 *
 * @param {Object} info - 包含卡片信息的对象
 * @param {string} info.id - 豆瓣 ID
 * @param {string} info.title - 标题
 * @param {string} info.url - 链接
 * @param {string} info.cover - 封面图片 URL
 * @param {string} info.author - 作者
 * @param {string} info.rating - 评分
 * @param {string} info.desc - 描述
 * @param {string} info.type - 类型
 * @returns {string} 生成的 HTML 代码
 */
export const generateDoubanCard = (info = {}) => {
  const title = escapeHtml(info.title);
  const author = info.author
    ? ` – ${escapeHtml(info.author)}`
    : '';

  const description = escapeHtml(info.desc);

  const safeUrl = getSafeUrl(info.url);
  const safeCover = getSafeUrl(info.cover);

  const type = ['book', 'music', 'movie'].includes(info.type)
    ? info.type
    : '';

  const rawRating = Number.parseFloat(info.rating);
  const hasRating = Number.isFinite(rawRating) && rawRating > 0;

  const rating = hasRating
    ? escapeHtml(info.rating)
    : '暂无评分';

  // 保留原有星级计算方式
  const star = hasRating
    ? Math.max(0, Math.floor(rawRating))
    : 0;

  const titleContent = safeUrl
    ? `
      <a
        href="${escapeHtml(safeUrl)}"
        class="cute"
        target="_blank"
        rel="noopener noreferrer"
        title="点击前往豆瓣查看「${title}」详情">${title}</a>
    `
    : title;

  return `
    <div class="douban-card">
      <div class="douban-card-cover">
        ${
          safeCover
            ? `
              <img
                class="douban-card-img loaded1"
                src="${escapeHtml(safeCover)}"
                alt="${title}"
                loading="lazy"
                decoding="async">
            `
            : ''
        }
      </div>

      <div class="douban-card-info">
        <div class="douban-card-title">
          ${titleContent}${author}
        </div>

        <div class="douban-card-rating">
          <span class="rating-star allstar${star} leading-4"></span>
          <span class="rating-text">${rating}</span>
        </div>

        <div class="douban-card-desc">${description}</div>
      </div>

      <div class="douban-card-type ${type}"></div>
    </div>
  `;
};
