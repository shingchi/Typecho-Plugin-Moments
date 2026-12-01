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

    if (
      !result ||
      !result.data ||
      !result.data.pagination ||
      !Array.isArray(result.data.moments)
    ) {
      throw new Error('动态接口返回的数据格式不正确');
    }

    const pages = Number(result.data.pagination.pages);

    return {
      moments: result.data.moments,
      pagination: {
        pages: Number.isFinite(pages) && pages > 0 ? pages : 1,
      },
    };
  }
}
