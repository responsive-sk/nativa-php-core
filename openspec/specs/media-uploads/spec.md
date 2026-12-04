# media-uploads Specification

## Purpose

An uploaded file is stored once and served back. The store decides which
formats it accepts and at what size, the route proves a path stays under
the upload root, and the response answers a byte range so a browser can
seek and loop a clip instead of fetching it whole.

## Requirements

### Requirement: The upload store accepts images, video, documents and text

The local store SHALL accept an upload whose server-detected MIME type
matches its extension, at most 10 MB, and SHALL refuse a file whose
detected type does not match its name. A local video SHALL be stored
without a thumbnail, and the remote provider SHALL keep refusing a
non-image.

#### Scenario: An MP4 is stored and servable

- GIVEN a valid clip under the store's size cap
- WHEN it is uploaded to the local store
- THEN the row names its path and `video/mp4`
- AND the stored path is servable
- PINS: modules/Uploads/tests/LocalStorageProviderTest.php::anMp4IsStoredAndServable

#### Scenario: A mismatch is still refused

- GIVEN a PNG renamed to `.mp4`
- WHEN it is uploaded
- THEN the store refuses it
- PINS: modules/Uploads/tests/LocalStorageProviderTest.php::anExtensionThatDoesNotMatchTheDetectedMimeIsNotServable

### Requirement: The upload surfaces list the formats they accept

The upload form and the picker's inline upload SHALL name every accepted
format in their `accept` attribute, video included, so the browser's own
picker offers a clip the store will keep.

#### Scenario: Both surfaces list the video formats

- GIVEN the upload form and the picker's inline upload
- WHEN their markup is rendered
- THEN each `accept` attribute names `video/mp4` and `video/webm`
- PINS: modules/Media/tests/MediaUploadFormTest.php::theFormListsTheVideoFormats

### Requirement: A served file answers a byte range

The serving route SHALL advertise `Accept-Ranges: bytes` and SHALL answer
a single `Range: bytes=<start>-<end>` with a 206, the slice and
`Content-Range`. A range at or past the end SHALL answer 416 with
`Content-Range: bytes */<size>`, and a malformed range SHALL be ignored
and the whole file served with 200.

#### Scenario: A range answers a partial

- GIVEN a stored file of a known size
- WHEN `Range: bytes=0-3` is requested
- THEN the response is a 206 with four bytes
- AND `Content-Range` names that slice and the size
- AND `Accept-Ranges: bytes` is advertised
- PINS: modules/Media/tests/ServeUploadedFileTest.php::aRangeAnswersAByteSlice

#### Scenario: A range past the end is refused

- GIVEN a stored file of a known size
- WHEN a range starting at its size is requested
- THEN the response is a 416
- AND `Content-Range` is `bytes */<size>`
- PINS: modules/Media/tests/ServeUploadedFileTest.php::aRangeAnswersAByteSlice

#### Scenario: A malformed range is the whole file

- GIVEN a stored file of a known size
- WHEN a header the route cannot parse is sent
- THEN the whole file is served with a 200
- AND the response is not a 416
- PINS: modules/Media/tests/ServeUploadedFileTest.php::aRangeAnswersAByteSlice
