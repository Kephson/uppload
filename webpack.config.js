const path = require('path');
const MiniCssExtractPlugin = require('mini-css-extract-plugin');

module.exports = {
  entry: {
    simple: './Resources/Private/JavaScript/simple.js'
  },
  output: {
    path: path.resolve(__dirname, './Resources/Public/Uppload'),
  },
  module: {
    rules: [
      {
        test: /\.css$/,
        use: [
          // No publicPath: URLs of assets referenced in CSS stay relative to the CSS file (never a build machine path)
          MiniCssExtractPlugin.loader,
          'css-loader'
        ],
      }
    ],
  },
  plugins: [
    new MiniCssExtractPlugin({
      filename: '[name].css',
    }),
  ],
};
