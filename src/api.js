/**
 * Moments API
 *
 * 负责动态列表请求及响应数据校验。
 */
export default class MomentApi {
  constructor(endpoint = '/api/moments') {
    this.endpoint = endpoint;
  }

  /**
   * 获取动态列表
   *
   * @param {Object} options
   * @param {number} options.page 当前页码
   * @param {number} options.pageSize 每页数量
   * @param {string|null} options.topic 当前话题
   * @param {AbortSignal} options.signal 请求取消信号
   * @returns {Promise<Object>}
   */
  async fetchMoments({
    page = 1,
    pageSize = 10,
    topic = null,
    signal,
  } = {}) {
    // 校验分页参数
    if (!Number.isInteger(page) || page < 1) {
      throw new TypeError('分页参数 page 必须是正整数');
    }

    if (!Number.isInteger(pageSize) || pageSize < 1) {
      throw new TypeError('分页参数 pageSize 必须是正整数');
    }

    const params = new URLSearchParams({
      page: String(page),
      pageSize: String(pageSize),
    });

    if (topic) {
      params.set('topic', topic);
    }

    const response = await fetch(
      `${this.endpoint}?${params.toString()}`,
      { signal }
    );

    if (!response.ok) {
      throw new Error(`请求失败：HTTP ${response.status}`);
    }

    const result = await response.json();

    // 校验接口顶层数据
    if (
      !result ||
      typeof result !== 'object' ||
      Array.isArray(result) ||
      !result.data ||
      typeof result.data !== 'object' ||
      Array.isArray(result.data)
    ) {
      throw new Error('动态接口返回的数据格式不正确');
    }

    const { pagination, moments } = result.data;

    // 校验分页对象
    if (
      !pagination ||
      typeof pagination !== 'object' ||
      Array.isArray(pagination)
    ) {
      throw new Error('动态接口返回的分页数据格式不正确');
    }

    // 校验动态列表
    if (!Array.isArray(moments)) {
      throw new Error('动态接口返回的动态列表格式不正确');
    }

    const pages = Number(pagination.pages);

    // 校验总页数
    if (!Number.isInteger(pages) || pages < 0) {
      throw new Error('动态接口返回的总页数不正确');
    }

    return {
      moments,
      pagination: {
        pages: pages > 0 ? pages : 1,
      },
    };
  }
}
