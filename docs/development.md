# 开发与发布

## 运行测试

在 Linux 上准备 Bash、Docker、OpenSSL、Python 3、Node.js 22、Chromium 和 Playwright Core。测试启动临时的 Typecho 容器，使用随机密码，模拟第三方响应。测试服务只监听隔离容器内的回环地址，不向宿主机发布端口。

```bash
npm install --no-save --no-package-lock playwright-core@1.66.1
bash tests/run.sh sqlite
bash tests/run.sh mysql
```

默认使用 `/usr/bin/chromium`，可用环境变量 `CHROMIUM` 指定其他路径。首次运行 Docker 需要拉取镜像。部署前请在目标服务器验证真实数据源的可用性。

## 维护与打包

正式构建需检出对应的版本标签，例如在 `v0.3.6` 上执行 `python3 .github/package.py 0.3.6`。开发时追加 `--dev`，文件名会带上提交编号。两种构建都要求工作区干净、版本号与主题和插件一致，产物在 `dist/`。

维护者推送形如 `v0.3.6` 的正式版本标签后，GitHub Actions 会从标签对应的源码构建安装包、发布到 Releases 并下载复核。验证通过后，校验文件会保存到默认分支的 `checksums/` 目录。
