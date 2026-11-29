
import postcss from 'rollup-plugin-postcss';
import { terser } from 'rollup-plugin-terser';
import resolve from '@rollup/plugin-node-resolve';
import commonjs from '@rollup/plugin-commonjs';

// 共享插件配置
const createPlugins = () => [
  resolve(),
  commonjs(),
  postcss({
    minimize: true,
    extract: true,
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
  {
    input: 'src/moments.js',
    output: {
      file: './assets/moments.js',
      format: 'iife',
      name: 'MomentsApp',
    },
    plugins: createPlugins(),
    watch: watchOptions,
  },
  {
    input: 'src/moments-upload.js',
    output: {
      file: './assets/moments-upload.js',
      format: 'iife',
      name: 'MomentsUpload',
    },
    plugins: createPlugins(),
    watch: watchOptions,
  },
];
