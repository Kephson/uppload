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
  'invalid_upload_directory',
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
 * Uploader for the EXT:uppload middleware.
 *
 * Unlike uppload's `xhrUploader`, it rejects on HTTP errors and invalid
 * responses (with an `Error` whose message is an i18n key), so uppload shows
 * the error and does not bind `undefined` to the image and hidden field.
 */
export const typo3Uploader = ({endpoint, fileKeyName = 'file'}) => (file, updateProgress) => new Promise((resolve, reject) => {
  const formData = new FormData();
  formData.append(fileKeyName, file);

  const xhr = new XMLHttpRequest();
  xhr.open('POST', endpoint, true);
  xhr.setRequestHeader('Accept', 'application/json');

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
