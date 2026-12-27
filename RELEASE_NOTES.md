# AI release notes

## Changes made for the Calendars app (December 2026)

### Added

- **Face templates.** `AI_Face`, `AI_Image.faceTemplate()`, the Node method `AI/Face/template`, the webhook `AI/webhook/face/template`, the endpoint `AI/face` (forget), the stream type `AI/face/template`, and the config `AI/face/enroll` (false), `AI/face/threshold` (0.6) and `AI/face/weights`. When enabled, `AI_after_Users_icon_changed` enrolls the face from the picture as uploaded, before the cutout step. See README.md.

### Changed

- `AI_after_Users_icon_changed` returns early only when neither `AI/face/enroll` nor `AI/image/autoFaceIcon` is on. The cutout step runs as it did, and only when `autoFaceIcon` is on.

### Known limits

- The recognition networks were run on a synthetic image and a picture with no face. A photo of a face was not available here, so a real template was not computed.
- Nothing here asks the person before the template is made. An app that turns on `AI/face/enroll` should say so where it takes the picture.
