// rollup.config.js
import postcss from 'rollup-plugin-postcss';
import { terser } from 'rollup-plugin-terser';
import resolve from '@rollup/plugin-node-resolve';
import commonjs from '@rollup/plugin-commonjs';

export default {
  input: 'src/moments.js',       // JS 入口文件
  output: {
    file: './assets/moments.js',   // 输出 JS 文件
    // format: 'esm',            // 模块格式 (iife/esm/cjs/umd 等)
    format: 'iife',            // 模块格式 (iife/esm/cjs/umd 等)
    name: 'MomentsApp',
  },
  watch: {
    // 监听哪些文件？默认是input及其依赖
    include: 'src/**',
    // 排除哪些文件？比如第三方库
    exclude: 'node_modules/**',
    // 是否在重新打包时清空控制台？默认false
    clearScreen: false,
    // 监听间隔（ms）：轮询模式下检查文件变化的频率（仅当fs.watch不可用时生效）
    interval: 1000
  },
  plugins: [
    resolve(),
    commonjs(),
    postcss({
      minimize: true,
      extract: true,
    }),
    terser({ // 压缩 JS
      compress: true,
      mangle: true,
      format: {
        comments: false
      }
    })
  ]
};
