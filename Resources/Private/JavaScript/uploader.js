/**
 * This file is part of the "uppload" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

/**
 * Error keys sent by the upload middleware (`error.messageKey`).
 * Each key needs a translation `errors.uppload_<key>` in the language object.
 */
const SERVER_ERROR_KEYS = [
  'authentication',
  'invalid_argument',
  'invalid_configuration',
  'invalid_file_extension',
  'invalid_file_size',
  'invalid_image_dimensions',
  'invalid_mime_type',
  'invalid_request_token',
  'invalid_upload_directory',
  'rate_limit_exceeded',
];

/**
 * Map the JSON error response of the middleware to an uppload i18n key.
 * Only known keys are used (never raw server text), because uppload renders
 * error messages as HTML.
 */
const getErrorKey = (json) => {
  const key = json && json.error ? json.error.messageKey : null;

  return SERVER_ERROR_KEYS.includes(key) ? `errors.uppload_${key}` : 'errors.upload_error';
};

/**
 * File extensions matching the image types uppload creates (canvas output), first one is used for renaming.
 */
const EXTENSIONS_BY_MIME_TYPE = {
  'image/jpeg': ['jpg', 'jpeg', 'jpe'],
  'image/png': ['png'],
  'image/webp': ['webp'],
};

/**
 * File name with an extension matching the actual content type.
 *
 * uppload re-encodes images before the upload (effects like Rotate create PNG, the compression creates JPEG
 * for images without transparency) but keeps the original file name, e.g. "photo.png" with JPEG content.
 * The middleware checks that the MIME type matches the extension, so the extension is adjusted here.
 */
export const getUploadFileName = (file) => {
  const name = file && typeof file.name === 'string' && file.name !== '' ? file.name : 'image';
  const extensions = EXTENSIONS_BY_MIME_TYPE[file && file.type];
  if (!extensions) {
    return name;
  }

  const match = name.match(/^(.*)\.([^./\\]+)$/);
  const baseName = match ? match[1] : name;
  const extension = match ? match[2].toLowerCase() : '';
  if (extensions.includes(extension)) {
    return name;
  }

  return `${baseName || 'image'}.${extensions[0]}`;
};

/**
 * Uploader for the EXT:uppload middleware.
 *
 * Unlike uppload's `xhrUploader`, it rejects on HTTP errors and invalid
 * responses (with an `Error` whose message is an i18n key), so uppload shows
 * the error and does not bind `undefined` to the image and hidden field.
 */
export const typo3Uploader = ({endpoint, fileKeyName = 'file', token = ''}) => (file, updateProgress) => new Promise((resolve, reject) => {
  const formData = new FormData();
  formData.append(fileKeyName, file, getUploadFileName(file));

  const xhr = new XMLHttpRequest();
  xhr.open('POST', endpoint, true);
  xhr.setRequestHeader('Accept', 'application/json');
  if (token) {
    xhr.setRequestHeader('X-Uppload-Token', token);
  }

  xhr.upload.addEventListener('progress', (event) => {
    if (event.lengthComputable && typeof updateProgress === 'function') {
      updateProgress(event.loaded / event.total);
    }
  });

  xhr.addEventListener('load', () => {
    let json = null;
    try {
      json = JSON.parse(xhr.responseText);
    } catch (error) {
      json = null;
    }

    const isSuccess = xhr.status >= 200 && xhr.status < 300
      && json !== null
      && json.status === 'ok'
      && typeof json.url === 'string'
      && json.url !== '';

    if (isSuccess) {
      resolve(json.url);
    } else {
      reject(new Error(getErrorKey(json)));
    }
  });
  xhr.addEventListener('error', () => reject(new Error('errors.response_not_ok')));
  xhr.addEventListener('abort', () => reject(new Error('errors.upload_aborted')));

  xhr.send(formData);
});
