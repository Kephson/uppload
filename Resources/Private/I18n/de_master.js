/**
 * German translation of the upload dialog (uppload), including the error messages of the upload middleware.
 * Keys must match en_master.js.
 */
export const de_master = {
  upload: "Hochladen",
  cancel: "Abbrechen",
  close: "Schließen",
  uploading: "Wird hochgeladen ...",
  uploaded: "Hochgeladen",
  fetching: "Bild wird von $1$ abgerufen ...",
  poweredBy: "Bereitgestellt von $1$",
  needHelp: "Benötigen Sie Hilfe?",
  units: {
    px: "px",
    "%": "%",
    deg: "°",
  },
  errors: {
    response_not_ok: "Beim Abrufen dieser Datei ist ein Fehler aufgetreten",
    unable_to_search: "Bei der Suche ist ein Fehler aufgetreten",
    invalid_service_url: "Dies ist keine $1$-URL",
    invalid_url: "Diese URL ist ungültig",
    upload_aborted: "Ihr Upload wurde abgebrochen",
    upload_error: "Beim Hochladen dieser Datei ist ein Fehler aufgetreten",
    file_type_not_allowed: "Dieser Dateityp wird nicht unterstützt",
    file_too_large: "Die Datei muss kleiner als $1$ sein",
    uppload_authentication: "Bitte melden Sie sich an, um Dateien hochzuladen",
    uppload_authorization: "Sie sind nicht berechtigt, Dateien hochzuladen",
    uppload_invalid_argument: "Die Upload-Anfrage ist ungültig",
    uppload_invalid_configuration: "Der Upload ist nicht korrekt konfiguriert",
    uppload_invalid_file_extension: "Dieser Dateityp ist nicht erlaubt",
    uppload_invalid_file_size: "Die Datei ist zu groß",
    uppload_invalid_image_dimensions: "Das Bild ist zu groß (Breite oder Höhe)",
    uppload_invalid_mime_type: "Der Dateiinhalt passt nicht zum Dateityp",
    uppload_invalid_request_token: "Die Seite ist abgelaufen. Bitte laden Sie die Seite neu und versuchen Sie es erneut",
    uppload_invalid_upload_directory: "Das Upload-Verzeichnis ist nicht verfügbar",
    uppload_rate_limit_exceeded: "Zu viele Uploads. Bitte versuchen Sie es später erneut",
  },
  help: {
    loading: "Hilfe wird geladen ...",
    close: "Hilfe schließen",
  },
  services: {
    default: {
      heading: "Bild auswählen",
    },
    local: {
      title: "Wählen Sie eine Datei",
      button: "Wählen Sie eine Datei aus",
      or: "oder",
      drop: "Ziehen Sie eine Datei hierher, um sie hochzuladen",
    },
    camera: {
      title: "Kamera",
      button: "Foto mit der Webcam",
      switch: "Kamera wechseln",
      waiting: "Warten auf den Kamerazugriff ...",
      unableToRead:
        "Wir können das Video nicht von Ihrer Kamera lesen. Dies kann daran liegen, dass Sie nicht die erforderliche Berechtigung erteilt haben oder dass Ihr Gerät den Kamerazugriff nicht unterstützt.",
    },
    microlink: {
      button: "Von $1$ importieren",
      label: "URL ($1$ $2$)",
      placeholder: "URL eingeben ($1$ $2$)",
      type: "Beitrag",
    },
    url: {
      title: "Direkte URL",
      label: "Bild-URL",
      placeholder: "Geben Sie eine Bild-URL ein",
    },
    instagram: {
      title: "Instagram",
    },
    facebook: {
      title: "Facebook",
    },
    flickr: {
      title: "Flickr",
      type: "Foto",
    },
    ninegag: {
      title: "9GAG",
      type: "Foto",
    },
    deviantart: {
      title: "DeviantArt",
    },
    artstation: {
      title: "ArtStation",
    },
    twitter: {
      title: "Twitter",
      type: "Foto-Tweet",
    },
    pinterest: {
      title: "Pinterest",
      type: "Pin",
    },
    flipboard: {
      title: "Flipboard",
      type: "Artikel",
    },
    fotki: {
      title: "Fotki",
      type: "Foto",
    },
    linkedin: {
      title: "LinkedIn",
    },
    reddit: {
      title: "Reddit",
    },
    tumblr: {
      title: "Tumblr",
    },
    weheartit: {
      title: "We Heart It",
    },
    screenshot: {
      title: "Bildschirmfoto",
      button: "Screenshot machen",
      label: "URL der Webseite",
      placeholder: "Geben Sie eine URL ein",
      loading: "Screenshot wird erstellt ...",
    },
    search: {
      button: "Auf $1$ suchen",
      label: "Nach einem Bild suchen",
      placeholder: "Suchbegriff eingeben",
      imagesPoweredBy: "Bilder bereitgestellt von $1$",
    },
    giphy: {
      title: "GIPHY",
    },
    unsplash: {
      title: "Unsplash",
    },
    pixabay: {
      title: "Pixabay",
    },
    pexels: {
      title: "Pexels",
    },
  },
  effects: {
    preview: {
      title: "Vorschau",
    },
    filters: {
      title: "Filter",
    },
    crop: {
      title: "Zuschneiden",
      aspectRatios: {
        free: "Frei",
        square: "Quadratisch",
      },
    },
    rotate: {
      title: "Drehen",
    },
    flip: {
      title: "Spiegeln",
      buttons: {
        horizontal: "Horizontal",
        vertical: "Vertikal",
      },
    },
    sharpen: {
      title: "Schärfen",
    },
    blur: {
      title: "Unschärfe",
    },
    brightness: {
      title: "Helligkeit",
    },
    contrast: {
      title: "Kontrast",
    },
    grayscale: {
      title: "Graustufen",
    },
    "hue-rotate": {
      title: "Farbton",
    },
    invert: {
      title: "Invertieren",
    },
    saturate: {
      title: "Sättigung",
    },
    sepia: {
      title: "Sepia",
    },
  },
};
