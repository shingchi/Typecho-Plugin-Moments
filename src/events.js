/**
 * Moments Events
 *
 * 统一处理页面交互和事件委托。
 */
export default class MomentEvents {
  constructor({
    momentsContainer,
    loadMoreContainer,
    currentTagContainer,
    onLoadMore,
    onRetry,
    onFilterTag,
    onClearTag,
  }) {
    this.momentsContainer = momentsContainer;
    this.loadMoreContainer = loadMoreContainer;
    this.currentTagContainer = currentTagContainer;

    // 确保回调均为有效函数
    this.onLoadMore =
      typeof onLoadMore === 'function' ? onLoadMore : () => {};

    this.onRetry =
      typeof onRetry === 'function' ? onRetry : () => {};

    this.onFilterTag =
      typeof onFilterTag === 'function' ? onFilterTag : () => {};

    this.onClearTag =
      typeof onClearTag === 'function' ? onClearTag : () => {};

    this.bindEvents();
  }

  /**
   * 绑定事件
   */
  bindEvents() {
    // 加载更多和重试
    this.loadMoreContainer.addEventListener('click', (event) => {
      if (!(event.target instanceof Element)) {
        return;
      }

      const button = event.target.closest('button[data-action]');

      if (!button || !this.loadMoreContainer.contains(button)) {
        return;
      }

      this.handleAction(button);
    });

    // 动态列表：话题标签和首次加载重试
    this.momentsContainer.addEventListener('click', (event) => {
      if (!(event.target instanceof Element)) {
        return;
      }

      const hashtag = event.target.closest('.hashtag');

      if (hashtag && this.momentsContainer.contains(hashtag)) {
        event.preventDefault();

        const tag = hashtag.dataset.tag;

        if (tag) {
          this.onFilterTag(tag);
        }

        return;
      }

      const button = event.target.closest('button[data-action]');

      if (
        button &&
        this.momentsContainer.contains(button)
      ) {
        this.handleAction(button);
      }
    });

    // 清除话题
    this.currentTagContainer.addEventListener('click', (event) => {
      if (!(event.target instanceof Element)) {
        return;
      }

      const button = event.target.closest(
        '[data-action="clear-tag"]'
      );

      if (button && this.currentTagContainer.contains(button)) {
        this.onClearTag();
      }
    });
  }

  /**
   * 处理按钮动作
   */
  handleAction(button) {
    if (button.disabled) {
      return;
    }

    const action = button.dataset.action;

    if (action === 'load-more') {
      this.onLoadMore();
      return;
    }

    if (action === 'retry') {
      const page = Number(button.dataset.page) || 1;
      this.onRetry(page);
    }
  }
}
