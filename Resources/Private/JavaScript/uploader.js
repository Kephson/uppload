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
  'authorization',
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
 * Request header with the upload token
 */
const TOKEN_HEADER = 'X-Uppload-Token';

/**
 * Parse the JSON response of the middleware (null if invalid).
 */
const parseJson = (xhr) => {
  try {
    return JSON.parse(xhr.responseText);
  } catch (error) {
    return null;
  }
};

/**
 * URL for a new upload token: the upload endpoint with "uppload=token" instead of "uppload=1".
 */
export const getTokenUrl = (endpoint) => {
  const base = typeof window !== 'undefined' && window.location ? window.location.href : 'http://localhost/';
  const url = new URL(endpoint, base);
  url.searchParams.set('uppload', 'token');

  return url.toString();
};

/**
 * Request a new upload token (never cached). Resolves with the token or an empty string.
 */
const fetchToken = (endpoint) => new Promise((resolve) => {
  const xhr = new XMLHttpRequest();
  xhr.open('GET', getTokenUrl(endpoint), true);
  xhr.setRequestHeader('Accept', 'application/json');
  xhr.addEventListener('load', () => {
    const json = parseJson(xhr);
    const isSuccess = xhr.status >= 200 && xhr.status < 300
      && json !== null && json.status === 'ok' && typeof json.token === 'string';
    resolve(isSuccess ? json.token : '');
  });
  xhr.addEventListener('error', () => resolve(''));
  xhr.addEventListener('abort', () => resolve(''));
  xhr.send();
});

/**
 * Send the file to the middleware. Resolves with the HTTP status and the parsed JSON response.
 */
const sendFile = ({endpoint, fileKeyName, token}, file, updateProgress) => new Promise((resolve, reject) => {
  const formData = new FormData();
  formData.append(fileKeyName, file, getUploadFileName(file));

  const xhr = new XMLHttpRequest();
  xhr.open('POST', endpoint, true);
  xhr.setRequestHeader('Accept', 'application/json');
  if (token) {
    xhr.setRequestHeader(TOKEN_HEADER, token);
  }

  xhr.upload.addEventListener('progress', (event) => {
    if (event.lengthComputable && typeof updateProgress === 'function') {
      updateProgress(event.loaded / event.total);
    }
  });

  xhr.addEventListener('load', () => resolve({status: xhr.status, json: parseJson(xhr)}));
  xhr.addEventListener('error', () => reject(new Error('errors.response_not_ok')));
  xhr.addEventListener('abort', () => reject(new Error('errors.upload_aborted')));

  xhr.send(formData);
});

const isTokenError = ({status, json}) => status === 403
  && json !== null && json.error && json.error.messageKey === 'invalid_request_token';

const isSuccess = ({status, json}) => status >= 200 && status < 300
  && json !== null
  && json.status === 'ok'
  && typeof json.url === 'string'
  && json.url !== '';

/**
 * Uploader for the EXT:uppload middleware.
 *
 * Unlike uppload's `xhrUploader`, it rejects on HTTP errors and invalid
 * responses (with an `Error` whose message is an i18n key), so uppload shows
 * the error and does not bind `undefined` to the image and hidden field.
 *
 * The token from the rendered form (`data-token`) is used first. If the server
 * rejects it (expired, or the form was cached for another frontend user), a new
 * token is requested and the upload is repeated once.
 */
export const typo3Uploader = ({endpoint, fileKeyName = 'file', token = ''}) => {
  let currentToken = token;

  return (file, updateProgress) => sendFile({endpoint, fileKeyName, token: currentToken}, file, updateProgress)
    .then((result) => {
      if (!isTokenError(result)) {
        return result;
      }

      return fetchToken(endpoint).then((newToken) => {
        if (newToken === '') {
          return result;
        }
        currentToken = newToken;

        return sendFile({endpoint, fileKeyName, token: currentToken}, file, updateProgress);
      });
    })
    .then((result) => {
      if (isSuccess(result)) {
        return result.json.url;
      }

      throw new Error(getErrorKey(result.json));
    });
};
