import './moments.css';
import { marked } from 'marked';
import {
  generateNeteaseMusicBox,
  generateBilibiliVideoBox,
  generateDoubanCard,
} from './helper.js';

export default class MomentsApp {
  constructor(domId = '#moments', pageSize = 10, config = {}) {
    this.config = config;
    this.pageSize = pageSize;
    this.state = {
      currentPage: 1,
      totalPages: 1,
      currentTag: null,
      isLoading: false
    };

    const urlParams = new URLSearchParams(window.location.search);
    this.state.currentTag = urlParams.get('topic');

    this.appContainer = document.querySelector(domId);
    this.createBaseStructure();
    this.bindEvents();

    // 初始化marked
    this.initMarkedRenderer();
  }

  // 创建基础DOM结构
  createBaseStructure() {
    // 创建标签过滤区域
    // 暂时去除外层div
    const currentTagContainer = document.createElement('div');
    currentTagContainer.id = 'current-tag';
    currentTagContainer.className = 'current-tag';

    // 创建动态容器
    const momentsContainer = document.createElement('div');
    // 替换id和class为moment-list
    momentsContainer.id = 'moment-list';
    momentsContainer.className = 'moment-list';
    momentsContainer.innerHTML = `
      <div class="loading-spinner">
        <svg viewBox="25 25 50 50" class="circular">
          <circle cx="50" cy="50" r="20" fill="none" class="path"></circle>
        </svg>
      </div>
    `;

    // 创建加载更多区域
    const loadMoreContainer = document.createElement('div');
    loadMoreContainer.id = 'load-more';
    loadMoreContainer.className = 'load-more';
    loadMoreContainer.innerHTML = `
      <button type="button" id="loadMoreBtn" class="load-more-btn" disabled>
          <i class="fas fa-spinner fa-spin"></i> 加载中...
      </button>
    `;

    // 暂时去除外层div
    this.appContainer.appendChild(currentTagContainer);
    this.appContainer.appendChild(momentsContainer);
    this.appContainer.appendChild(loadMoreContainer);

    // 保存DOM引用
    this.momentsContainer = momentsContainer;
    this.loadMoreBtn = document.getElementById('loadMoreBtn');
    this.loadMoreContainer = loadMoreContainer;
    // 暂时去除外层div
    this.currentTagContainer = currentTagContainer;
  }

  init() {

    this.fetchMoments();
  }

  // 绑定事件
  bindEvents() {
    this.loadMoreBtn.addEventListener('click', () => this.loadMore());

    // 事件委托处理标签点击
    this.momentsContainer.addEventListener('click', (e) => {
      if (e.target.classList.contains('hashtag')) {
        // 阻止默认点击行为
        e.preventDefault();

        const tag = e.target.dataset.tag;
        this.filterByTag(tag);
      }
    });
  }

  // 加载更多
  loadMore() {
    this.state.currentPage += 1;
    this.fetchMoments();
  }

  // 切换标签
  filterByTag(tag) {
    // 不刷新页面，更新地址栏
    const url = new URL(window.location.href);
    url.searchParams.set('topic', tag);
    history.replaceState(null, '', url.toString());

    this.state.currentTag = tag;
    this.state.currentPage = 1;
    this.fetchMoments();

    window.scrollTo({
      top: 0,
      behavior: 'smooth'
    });
  }

  // 清除标签筛选
  clearTagFilter() {
    // 不刷新页面，更新地址栏
    const url = new URL(window.location.href);
    url.searchParams.delete('topic');
    history.replaceState(null, '', url.toString());

    this.state.currentTag = null;
    this.state.currentPage = 1;
    this.fetchMoments();

    window.scrollTo({
      top: 0,
      behavior: 'smooth'
    });
  }

  // 获取动态数据
  async fetchMoments() {
    this.state.isLoading = true;
    this.updateLoadingState();

    try {
      let url = `/api/moments?pageSize=${this.pageSize}&page=${this.state.currentPage}`;
      if (this.state.currentTag) {
        url += `&topic=${this.state.currentTag}`;
      }

      const response = await fetch(url);
      const ret = await response.json();
      // console.log(ret);
      this.state.totalPages = ret.data.pagination.pages;
      const data = ret.data.moments || [];

      // 重置容器（如果是第一页）
      if (this.state.currentPage === 1) {
        this.momentsContainer.innerHTML = '';
        this.resetLoadMoreContainer();
      }

      if (data.length === 0) {
        this.momentsContainer.innerHTML = `
          <div class="no-more">
            <p>没有找到相关动态</p>
          </div>
        `;
        return;
      }

      // 渲染动态
      data.forEach(moment => {
        const momentElement = this.createMomentElement(moment);
        this.momentsContainer.appendChild(momentElement);
      });

      // 更新加载更多按钮状态
      this.updateLoadMoreState();

      // 更新当前标签显示
      this.updateCurrentTagDisplay();
    } catch (error) {
      console.error('加载动态失败:', error);
      this.momentsContainer.innerHTML = `
        <div class="error-message">
          <p>加载动态失败，请稍后再试</p>
          <button type="button" class="load-more-btn" onclick="momentsApp.fetchMoments()">
            重新加载
          </button>
        </div>
      `;
    } finally {
      this.state.isLoading = false;
      this.updateLoadingState();
    }
  }

  // 创建动态元素
  createMomentElement(moment) {
    // 处理话题标签
    let content = moment.content;
    const element = document.createElement('div');
    element.className = 'moment-item';
    element.innerHTML = `
      <div class="moment-card">
        <div class="moment-content">${marked.parse(moment.content)}</div>
      </div>
      <div class="moment-meta">
        <span class="moment-time">${moment.dateWord}</span>
      </div>
    `;
    // <span class="moment-from">来自「${moment.ip}」</span>
    return element;
  }

  // 更新加载状态
  updateLoadingState() {
    if (this.state.isLoading) {
      this.loadMoreBtn.disabled = true;
      this.loadMoreBtn.innerHTML = `^_^努力加载中...`;
    } else {
      this.loadMoreBtn.disabled = false;
      this.loadMoreBtn.innerHTML = `加载更多 (${this.state.currentPage}/${this.state.totalPages})`;
    }
  }

  // 更新加载更多按钮状态
  updateLoadMoreState() {
    if (this.state.currentPage >= this.state.totalPages) {
      // this.loadMoreContainer.innerHTML = `
      //   <div class="no-more">
      //     <p>已加载全部动态</p>
      //   </div>
      // `;
      this.loadMoreContainer.innerHTML = ``;
    } else {
      this.loadMoreContainer.innerHTML = `
        <button type="button" id="loadMoreBtn" class="load-more-btn">
          加载更多 (${this.state.currentPage}/${this.state.totalPages})
        </button>
      `;
      // 重新绑定事件
      document.getElementById('loadMoreBtn').addEventListener('click', () => this.loadMore());
    }
  }

  // 重置加载更多容器
  resetLoadMoreContainer() {
    this.loadMoreContainer.innerHTML = `
      <button type="button" id="loadMoreBtn" class="load-more-btn">
        加载更多 (${this.state.currentPage}/${this.state.totalPages})
      </button>
    `;
    // 重新绑定事件
    document.getElementById('loadMoreBtn').addEventListener('click', () => this.loadMore());
  }

  // 更新当前标签显示
  updateCurrentTagDisplay() {
    this.currentTagContainer.innerHTML = '';

    if (this.state.currentTag) {
      const tagPill = document.createElement('div');
      tagPill.className = 'tag-pill';
      tagPill.innerHTML = `
        ${this.state.currentTag}
        <span class="close" id="clearTagBtn">×</span>
      `;

      const label = document.createElement('div');
      label.className = 'tag-label';
      label.textContent = '当前话题:';

      this.currentTagContainer.appendChild(label);
      this.currentTagContainer.appendChild(tagPill);

      // this.filterMessage.textContent = `当前显示包含 #${this.state.currentTag} 标签的动态`;

      // 添加清除标签事件
      document.getElementById('clearTagBtn').addEventListener('click', () => this.clearTagFilter());
    }
    // else {
    //   this.filterMessage.textContent = "点击动态中的话题标签可筛选相关动态";
    // }
  }

  // 自定义marked渲染器
  initMarkedRenderer() {
    // 方法简写中 this 指向 marked 渲染器, 先保存应用实例
    const renderer = new marked.Renderer();
    const config = this.config;

    renderer.link = function (token) {
      // 解析网易云音乐
      if (token.href.includes('music.163.com') && token.href.includes('id=')) {
        const matchs = token.href.match(/(song|program)\?id=(\d+)/);
        if (matchs && matchs[1] && matchs[2]) {
          let type = matchs[1] === 'program' ? 3 : 2;

          return generateNeteaseMusicBox(type, matchs[2], config);
        }
      }

      // 解析bilibili
      if (token.href.includes('bilibili.com/video/')) {
        const matchs = token.href.match(/\/video\/((?:av[\d]{1,10})|(?:BV[\w]{10}))/);
        if (matchs && matchs[1]) {
          return generateBilibiliVideoBox(matchs[1]);
        }
      }

      // 解析豆瓣
      if (token.href.includes('douban.com')) {
        const matchs = token.href.match(/https?:\/\/(book|music|movie)\.douban\.com\/subject\/(\d+)\/?/);
        if (matchs && matchs[1] && matchs[2]) {
          const metadata = token.text.split('|');
          const defaultProxy = 'https://douban-proxy.deno.dev/?url=';
          const doubanProxy = config.doubanProxy ?? defaultProxy;
          const info = {
            id: matchs[2],
            type: matchs[1],
            title: metadata[0],
            author: metadata[4],
            rating: metadata[1],
            desc: metadata[2],
            cover: metadata[3] ? `${doubanProxy}${metadata[3]}` : `${doubanProxy}https://img3.doubanio.com/view/subject/s/public/s${matchs[2]}.jpg`,
            url: token.href,
          };

          return generateDoubanCard(info);
        }
      }

      // return `<a href="${token.href}" target="_blank">${token.text}</a>`;

      // 渲染链接内部内联元素，支持图片嵌套链接。
      const inner = token.tokens
        ? this.parser.parseInline(token.tokens)
        : token.text;

      return `<a href="${token.href}" target="_blank" rel="noopener noreferrer">${inner}</a>`;
    };

    marked.use({ renderer });
  }
}
