import '../Stylesheet/style.css';

import {
  Uppload,
  Local,
  Crop,
  Rotate,
} from "uppload";
import {typo3Uploader} from "./uploader.js";
import {en_master} from "../I18n/en_master.js";

const upploadElements = document.getElementsByClassName('powermail_uppload');

Array.prototype.forEach.call(upploadElements, function (el) {

  let pic = el.dataset.pic;
  let btn = el.dataset.btn;
  let input = el.dataset.input;
  let maxwidth = el.dataset.maxwidth;
  let maxheight = el.dataset.maxheight;
  let maxFileSize = el.dataset.maxFileSize;

  let uploader = new Uppload({
    lang: en_master,
    uploader: typo3Uploader({
      endpoint: "/?uppload=1",
      fileKeyName: "file"
    }),
    bind: [
      document.querySelector(pic),
      document.querySelector(input)
    ],
    call: [
      document.querySelector(btn),
      document.querySelector(pic)
    ],
    maxWidth: maxwidth,
    maxHeight: maxheight
  });
  uploader.use([new Local({
    maxFileSize: maxFileSize,
    mimeTypes: ["image/png", "image/jpeg", "image/pjpeg", "image/x-citrix-jpeg"]
  })]);
  uploader.use([
    new Crop(),
    new Rotate()
  ]);

});

