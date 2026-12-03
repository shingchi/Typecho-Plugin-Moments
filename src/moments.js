import './moments.css';

import MomentApi from './api.js';
import MomentRenderer from './renderer.js';
import MomentEvents from './events.js';

/**
 * Moments App
 *
 * 应用入口和状态协调。
 */
export default class MomentsApp {
  constructor(domId = '#moments', pageSize = 10, config = {}) {
    this.config = config;
    this.pageSize = pageSize;

    this.state = {
      currentPage: 1,
      totalPages: 1,
      currentTag: new URLSearchParams(window.location.search).get('topic'),
      isLoading: false,
      loadingPage: null,
    };

    this.requestId = 0;
    this.abortController = null;

    // 防止重复初始化
    this.initialized = false;

    this.appContainer = document.querySelector(domId);

    if (!this.appContainer) {
      throw new Error(`Moments 容器不存在: ${domId}`);
    }

    this.createBaseStructure();

    this.api = new MomentApi();

    this.renderer = new MomentRenderer({
      momentsContainer: this.momentsContainer,
      loadMoreContainer: this.loadMoreContainer,
      currentTagContainer: this.currentTagContainer,
      config: this.config,
    });

    this.events = new MomentEvents({
      momentsContainer: this.momentsContainer,
      loadMoreContainer: this.loadMoreContainer,
      currentTagContainer: this.currentTagContainer,

      onLoadMore: () => this.loadMore(),

      onRetry: (page) => this.fetchMoments(page),

      onFilterTag: (tag) => this.filterByTag(tag),

      onClearTag: () => this.clearTagFilter(),
    });

    this.renderer.updateCurrentTag(this.state.currentTag);
  }

  /**
   * 创建基础 DOM 结构
   */
  createBaseStructure() {
    const currentTagContainer = document.createElement('div');
    currentTagContainer.id = 'current-tag';
    currentTagContainer.className = 'current-tag';

    const momentsContainer = document.createElement('div');
    momentsContainer.id = 'moment-list';
    momentsContainer.className = 'moment-list';

    const loadMoreContainer = document.createElement('div');
    loadMoreContainer.id = 'load-more';
    loadMoreContainer.className = 'load-more';

    this.appContainer.appendChild(currentTagContainer);
    this.appContainer.appendChild(momentsContainer);
    this.appContainer.appendChild(loadMoreContainer);

    this.currentTagContainer = currentTagContainer;
    this.momentsContainer = momentsContainer;
    this.loadMoreContainer = loadMoreContainer;
  }

  /**
   * 初始化应用
   */
  async init() {
    if (this.initialized) return;

    this.initialized = true;

    await this.fetchMoments(1);
  }

  /**
   * 确保 Markdown 解析器初始化完成
   *
   * Marked 加载失败时保留重试能力。
   *
   * @param {number} page 当前请求页码
   * @returns {Promise<boolean>}
   */
  async ensureRendererReady(page = 1) {
    try {
      await this.renderer.init();
      return true;
    } catch (error) {
      console.error('Marked 加载失败:', error);
      this.renderer.showError(page);
      return false;
    }
  }

  /**
   * 加载下一页
   */
  loadMore() {
    if (this.state.isLoading) {
      return;
    }

    if (this.state.currentPage >= this.state.totalPages) {
      return;
    }

    this.fetchMoments(this.state.currentPage + 1);
  }

  /**
   * 话题筛选
   */
  filterByTag(tag) {
    if (!tag || tag === this.state.currentTag) {
      return;
    }

    this.state.currentTag = tag;
    this.state.currentPage = 1;
    this.state.totalPages = 1;

    this.updateUrlTag(tag);
    this.renderer.updateCurrentTag(tag);

    this.fetchMoments(1);
    this.scrollToTop();
  }

  /**
   * 清除话题筛选
   */
  clearTagFilter() {
    if (!this.state.currentTag) {
      return;
    }

    this.state.currentTag = null;
    this.state.currentPage = 1;
    this.state.totalPages = 1;

    this.updateUrlTag(null);
    this.renderer.updateCurrentTag(null);

    this.fetchMoments(1);
    this.scrollToTop();
  }

  /**
   * 同步 URL 中的话题参数
   */
  updateUrlTag(tag) {
    const url = new URL(window.location.href);

    if (tag) {
      url.searchParams.set('topic', tag);
    } else {
      url.searchParams.delete('topic');
    }

    window.history.replaceState(null, '', url.toString());
  }

  /**
   * 页面滚动到顶部
   */
  scrollToTop() {
    window.scrollTo({
      top: 0,
      behavior: 'smooth',
    });
  }

  /**
   * 获取动态
   *
   * @param {number} page 请求页码
   */
  async fetchMoments(page = 1) {
    // 确保 Marked 已经加载
    if (!(await this.ensureRendererReady(page))) {
      return;
    }

    const isFirstPage = page === 1;

    // 普通加载更多期间不允许重复请求
    if (this.state.isLoading && !isFirstPage) {
      return;
    }

    // 取消之前的请求
    if (this.abortController) {
      this.abortController.abort();
    }

    const controller = new AbortController();
    this.abortController = controller;

    const requestId = ++this.requestId;

    this.state.isLoading = true;
    this.state.loadingPage = page;

    if (isFirstPage) {
      this.renderer.showInitialLoading();
    } else {
      this.renderer.showLoadingMore();
    }

    try {
      const result = await this.api.fetchMoments({
        page,
        pageSize: this.pageSize,
        topic: this.state.currentTag,
        signal: controller.signal,
      });

      // 忽略已经过期的请求
      if (requestId !== this.requestId) {
        return;
      }

      const moments = result.moments;
      const totalPages = result.pagination.pages;

      // 只有请求成功后才更新页码
      this.state.currentPage = page;
      this.state.totalPages = totalPages;

      if (moments.length === 0) {
        if (isFirstPage) {
          this.renderer.showEmptyState();
        }

        this.renderer.updateCurrentTag(this.state.currentTag);

        this.renderer.updateLoadMore(
          this.state.currentPage,
          this.state.totalPages
        );

        return;
      }

      this.renderer.renderMoments(moments, !isFirstPage);

      this.renderer.updateCurrentTag(this.state.currentTag);

      this.renderer.updateLoadMore(
        this.state.currentPage,
        this.state.totalPages
      );

    } catch (error) {
      // 安全判断异常类型
      if (error?.name === 'AbortError') {
        return;
      }

      // 忽略已经过期的请求
      if (requestId !== this.requestId) {
        return;
      }

      console.error('加载动态失败:', error);

      this.renderer.showError(page);

    } finally {
      // 只有当前请求可以修改请求状态
      if (requestId === this.requestId) {
        this.state.isLoading = false;
        this.state.loadingPage = null;
        this.abortController = null;
      }
    }
  }
}
