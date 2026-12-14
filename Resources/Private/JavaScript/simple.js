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
  // Limits from the extension settings; 0 or missing = no limit
  let maxwidth = parseInt(el.dataset.maxwidth, 10) || undefined;
  let maxheight = parseInt(el.dataset.maxheight, 10) || undefined;
  let maxFileSize = parseInt(el.dataset.maxFileSize, 10) || undefined;
  // Rendered by the partial with the site path of the TYPO3 installation (e.g. "/cms/?uppload=1")
  let endpoint = el.dataset.endpoint || "/?uppload=1";
  // Signed upload token rendered by the partial, sent in the header "X-Uppload-Token"
  let token = el.dataset.token || "";

  let uploader = new Uppload({
    lang: en_master,
    uploader: typo3Uploader({
      endpoint: endpoint,
      token: token,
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

