import '../Stylesheet/style.css';

import {
  Uppload,
  Local,
  Crop,
  Rotate,
} from "uppload";
import {typo3Uploader} from "./uploader.js";
import {en_master} from "../I18n/en_master.js";
import {de_master} from "../I18n/de_master.js";

/**
 * Translations of the upload dialog by language code (attribute "data-lang", label "dialog_language")
 */
const LANGUAGES = {
  en: en_master,
  de: de_master,
};

const upploadElements = document.getElementsByClassName('powermail_uppload');

Array.prototype.forEach.call(upploadElements, function (el) {

  let pic = el.dataset.pic;
  let btn = el.dataset.btn;
  let input = el.dataset.input;
  // Limits from the extension settings; 0 or missing = no limit
  let maxwidth = parseInt(el.dataset.maxwidth, 10) || undefined;
  let maxheight = parseInt(el.dataset.maxheight, 10) || undefined;
  let maxFileSize = parseInt(el.dataset.maxFileSize, 10) || undefined;
  // Image types of the setting "file_extensions"; the default list only for templates without the attribute
  let mimeTypes = el.dataset.mimeTypes !== undefined
    ? el.dataset.mimeTypes.split(',').filter(Boolean)
    : ["image/png", "image/jpeg", "image/pjpeg", "image/x-citrix-jpeg"];
  // Images are converted before the upload: JPEG (PNG with transparency), WebP or PNG, depending on the allowed extensions
  let outputMimeType = el.dataset.outputMimeType || undefined;
  // Rendered by the partial with the site path of the TYPO3 installation (e.g. "/cms/?uppload=1")
  let endpoint = el.dataset.endpoint || "/?uppload=1";
  // Signed upload token rendered by the partial, sent in the header "X-Uppload-Token"
  let token = el.dataset.token || "";
  // Language of the site, rendered by the partial; unknown languages fall back to English
  let lang = LANGUAGES[el.dataset.lang] || en_master;

  let uploader = new Uppload({
    lang: lang,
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
    maxHeight: maxheight,
    compressionToMime: outputMimeType
  });
  uploader.use([new Local({
    maxFileSize: maxFileSize,
    mimeTypes: mimeTypes
  })]);
  uploader.use([
    new Crop(),
    new Rotate()
  ]);

});

