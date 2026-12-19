<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<!-- Generado desde config/templates/launchd/job.plist.tpl — NO editar el generado. -->
<plist version="1.0">
<dict>
    <key>Label</key>
    <string>com.melenudos.@@JOB_NAME@@</string>
    <key>ProgramArguments</key>
    <array>
        <string>/bin/bash</string>
        <string>@@JOB_SCRIPT@@</string>
    </array>
    <key>WorkingDirectory</key>
    <string>@@PROJECT_ROOT@@</string>
    <key>StartInterval</key>
    <integer>@@JOB_INTERVAL@@</integer>
    <key>RunAtLoad</key>
    <false/>
    <key>EnvironmentVariables</key>
    <dict>
        <key>PATH</key>
        <string>@@BREW_PREFIX@@/bin:/usr/bin:/bin:/usr/sbin:/sbin</string>
    </dict>
    <key>StandardOutPath</key>
    <string>@@PROJECT_ROOT@@/storage/logs/job-@@JOB_NAME@@.log</string>
    <key>StandardErrorPath</key>
    <string>@@PROJECT_ROOT@@/storage/logs/job-@@JOB_NAME@@.log</string>
    <key>Nice</key>
    <integer>10</integer>
</dict>
</plist>
