import {en} from "uppload";

/**
 * English uppload translation, extended with the error messages of the
 * EXT:uppload middleware (see Resources/Private/JavaScript/uploader.js).
 */
export const en_master = {
  ...en,
  errors: {
    ...en.errors,
    uppload_authentication: "Please log in to upload files",
    uppload_invalid_argument: "The upload request is invalid",
    uppload_invalid_configuration: "The upload is not configured correctly",
    uppload_invalid_file_extension: "This file type is not allowed",
    uppload_invalid_mime_type: "The file content does not match its file type",
    uppload_invalid_upload_directory: "The upload directory is not available",
  },
};
