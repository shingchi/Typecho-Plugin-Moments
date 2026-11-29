/**
 * 生成网易云音乐播放器 HTML 代码
 * @param {number} type - 音乐类型
 * @param {string} id - 音乐 ID
 * @param {Object} config - 配置对象
 * @returns {string} 生成的 HTML 代码
 */
export const generateNeteaseMusicBox = (type, id, config) => {
  const height = config.smallMode ? 52 :  86;
  const pHeight = height - 20;
  const width = config.autoWidth ? '100%' : config.smallMode ? 298 : 330;
  // if (config.autoWidth) {
  //   const width = '100%';
  // } else {
  //   const width = config.smallMode ? 298 : 330;
  // }

  return `
    <div class="netease-music">
      <iframe
        src="//music.163.com/outchain/player?type=${type}&id=${id}&auto=0&height=${pHeight}"
        frameborder="no"
        border="0"
        marginwidth="0"
        marginheight="0"
        width="${width}"
        height="${height}"
        referrerpolicy="no-referrer">
      </iframe>
    </div>
  `;
}

/**
 * 生成哔哩哔哩视频播放器 HTML 代码
 * @param {string} id - 视频 ID
 * @returns {string} 生成的 HTML 代码
 */
export const generateBilibiliVideoBox = (id) => {
  return `
    <div class="bilibili-video">
      <iframe
        class="bilibili-video-iframe"
        src="//www.bilibili.com/blackboard/html5mobileplayer.html?bvid=${id}&as_wide=1&high_quality=1&danmaku=0"
        scrolling="no"
        border="0"
        frameborder="no"
        framespacing="0"
        allowfullscreen="true">
      </iframe>
    </div>
  `;
}

/**
 * 生成豆瓣卡片 HTML 代码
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
export const generateDoubanCard = (info) => {
  let author = info.author ? ' – ' + info.author : '';
  let rating = (info.rating && parseInt(info.rating) !== 0) ? info.rating : '暂无评分';
  // 星星直接四舍五入
  let star = Math.floor(info.rating);
  return `
    <div class="douban-card">
      <div class="douban-card-cover">
        <img class="douban-card-img loaded1" src="${info.cover}" alt="${info.title}">
      </div>
      <div class="douban-card-info">
        <div class="douban-card-title">
          <a href="${info.url}" class="cute" target="_blank" rel="noreferrer" title="点击前往豆瓣查看「${info.title}」详情">${info.title}</a>${author}
        </div>
        <div class="douban-card-rating">
          <span class="rating-star allstar${star} leading-4"></span>
          <span class="rating-text">${rating}</span>
        </div>
        <div class="douban-card-desc">${info.desc}</div>
      </div>
      <div class="douban-card-type ${info.type}"></div>
    </div>
  `;
}
