> [OpenBook](README.md) · [Italiano](media.it.md)

# Images, video and storage

[Images](#image-processing) · [S3 storage](#object-storage--media-and-images) · [Video](#video)

In the instance content settings choose the file count per post or comment
and the individual size limit. The initial local limit is 4. Incoming posts
can carry up to 20 attachments independently of local limits.

Check `upload_max_filesize`, `max_file_uploads` and `post_max_size` in the
website PHP configuration and the proxy limit. The request must fit all
files together plus form data. Test a multi-file upload too.

## Image processing

GD is the default. In **Admin → Images**, you can enable libvips for post
and comment attachments and event covers. Install `vips` and `vipsheader`
on the video worker as well for mixed posts. Enter `vips` if available on
PHP’s PATH or an absolute path such as `/usr/local/bin/vips`. PHP must be
able to start external processes.

Before enabling it, OpenBook checks for libvips 8.19.0 or later, JPEG,
Ultra HDR, PNG, WebP and HEIF codecs and 10-bit AVIF encoding and decoding.
For new supported HDR photos without transparency, allow space for two
full-size files (Ultra HDR JPEG and HDR AVIF) plus a preview when needed.
Disabling libvips leaves previously published files unchanged.
Ultra HDR JPEGs requiring EXIF rotation need temporary space in PHP’s
temporary directory (about 12 bytes per pixel). OpenBook regenerates the
gain map after rotation and removes the temporary file when done.
If only the full-size AVIF encoding fails, Web and REST clients receive
the Ultra HDR JPEG. If the main file or preview conversion fails, OpenBook
logs a warning and retries with GD, which may lose HDR.
If no decoder is available, the upload fails. With libvips disabled and
GD absent, supported uploads are stored without re-encoding, metadata
removal or thumbnails.

With processing enabled, standard JPEG, WebP and AVIF photos normally
publish as WebP. PNG stays lossless and GIF remains unchanged. For static
images over 900 px on the long side OpenBook creates an AVIF preview or
uses WebP as a fallback when available. Check with a new upload. Existing
photos are not converted again.

### Camera details and privacy

Sharing camera settings is off by default. Enable PHP `exif` to read JPEG
metadata. PNG, WebP and AVIF also require libvips with `vipsheader`.
Apps can supply values even without these tools. Only supported technical
fields are shared with the author’s consent. This preference does not strip
metadata from unchanged files. Check a new upload before describing your
policy to users.

## Object storage — media and images

**Admin → Object storage** (`/admin/object-storage`) configures an S3-compatible
destination for new media: image, audio and prepared video attachments with
their thumbnails/posters, person and community avatars/covers, favicons, PWA
icons and the instance background. Existing files stay in their current
location; enabling storage does not transfer the archive.

### Configuration and verification

Choose Cloudflare R2, Amazon S3, DigitalOcean Spaces, OVHcloud Object Storage S3
or Other S3-compatible storage, then supply bucket and credentials. R2 needs
the Account ID; AWS and Spaces need the region; OVHcloud and Other need the
region and HTTPS endpoint supplied by the service. Other supports path-style
addressing. Presets simplify configuration and must be checked with your bucket.

Save before using **Verify connection**: it writes a small temporary object,
reads and compares its contents, then deletes it. If cleanup fails, inspect
`openbook-connection-test/` in the bucket. The check uses saved configuration,
has a 15-second timeout per operation and does not check the public URL.

Leave the password empty to keep the stored secret. Preserve `APP_KEY`
along with the database to recover it.

### New uploads and delivery

**Enable for new uploads** selects the bucket for new files. Turning it off
sends new uploads to the local disk; objects already recorded on S3 keep using
the bucket. Preserve configuration and credentials while objects remain there.
If an S3 write fails, the upload reports an error without falling back to the
local disk.

**Serve directly from object storage** selects delivery for S3 objects,
including existing ones. Supply the public base URL of the bucket/CDN,
including any bucket path required by the provider. Browsers, REST and
ActivityPub use that URL directly, without transferring bytes through the
instance. Do not use the authenticated API endpoint as the public URL.

Configure public access with the provider: OpenBook does not change bucket
policies or set object ACLs. Turning direct delivery off does not revoke
previously distributed URLs, public access or cached copies. The setting does
not change local file URLs.

With direct delivery disabled, OpenBook reads from the bucket and streams
attachments through `/media-files/...` and other assets through `/asset-files/...`.
The bucket may remain private. Asset URLs change when images are replaced;
manifests and ActivityPub documents use current URLs. External federated images
remain external.

### Switch destinations

Only one S3 destination is configured. Before changing provider, bucket or
endpoint, transfer objects externally while preserving their keys and verify
the new destination. OpenBook does not manage historical buckets.

Keep existing local files too. Copying them to the bucket does not change
previously distributed URLs. Protect objects separately and reserve local
space for processing. After each change test both an existing and a new
attachment. When OpenBook serves the file, 404 indicates a missing object
and 503 an access or configuration problem.

## Video

For Docker and Kubernetes enable the video service following your deployment
guide. On a conventional server follow the procedure below.

### Video worker (only when video support is enabled)

Local video uploads are **disabled by default**. An administrator must enable
them from the instance settings after configuring working `ffmpeg` and
`ffprobe` executables. Instances that keep the feature disabled need neither
tool and continue to accept images and audio as before.

Video transcoding is deliberately excluded from `openbook:cron` and from the
web cron endpoint. The recommended setup is a permanent CLI process:

```bash
php /path/to/openbook/artisan openbook:process-videos
```

The worker polls every five seconds, handles SIGTERM/SIGINT gracefully and
checks FFmpeg/ffprobe before claiming work. `--once` processes at most one
queued post and is useful for diagnostics. Multiple workers can coexist:
each job is assigned exclusively to prevent duplicate publication.

As a simpler, higher-latency alternative, a system cron may run one queued
post per invocation:

```cron
* * * * * php /path/to/openbook/artisan openbook:process-videos --once >/dev/null 2>&1
```

This command is CLI-only and must not be exposed through a web endpoint. Since
each invocation handles at most one post, the permanent worker is preferable
for instances where video uploads may accumulate.

Example systemd `ExecStart`:

```ini
ExecStart=/usr/bin/php /path/to/openbook/artisan openbook:process-videos
Restart=always
RestartSec=5
TimeoutStopSec=960
```

Equivalent Supervisor program command:

```ini
command=/usr/bin/php /path/to/openbook/artisan openbook:process-videos
autostart=true
autorestart=true
stopwaitsecs=960
numprocs=1
```

Use an absolute project path and the same operating-system user that owns the
Openbook storage directories. Increase `numprocs` only when the host has enough
CPU, memory and I/O capacity for concurrent FFmpeg processes.
