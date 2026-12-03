
import path from 'node:path';

import postcss from 'rollup-plugin-postcss';
import { terser } from 'rollup-plugin-terser';
import { nodeResolve } from '@rollup/plugin-node-resolve';
import commonjs from '@rollup/plugin-commonjs';

// 共享插件配置
const createPlugins = (cssFile) => [
  nodeResolve(),
  commonjs(),

  postcss({
    minimize: true,
    extract: path.resolve(cssFile),
  }),

  terser({
    compress: true,
    mangle: true,
    format: {
      comments: false,
    },
  }),
];

// 共享监听配置
const watchOptions = {
  include: 'src/**',
  exclude: 'node_modules/**',
  clearScreen: false,
  buildDelay: 1000,
};

export default [
  // Moments 动态列表
  {
    input: 'src/moments.js',

    output: {
      dir: './assets',
      format: 'es',

      // 主入口文件
      entryFileNames: 'moments.js',

      // 动态导入模块单独输出
      chunkFileNames: 'chunks/[name]-[hash].js',

      // 其他资源文件
      assetFileNames: '[name]-[hash][extname]',
    },

    plugins: createPlugins('./assets/moments.css'),

    watch: watchOptions,
  },

  // Moments 动态发布和附件上传
  {
    input: 'src/moments-upload.js',

    output: {
      file: './assets/moments-upload.js',
      format: 'iife',
      name: 'MomentsUpload',
    },

    plugins: createPlugins('./assets/moments-upload.css'),

    watch: watchOptions,
  },
];
