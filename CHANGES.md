# Changelog — mod_moodlereader

## [0.1.5] - 2026-11-21

- The quiz timer's heartbeat and the Safe Exam Browser key check now use Moodle's web services
  (External Services, called through core/ajax) instead of the plugin's own AJAX scripts, as the Moodle
  Plugins directory review asked (GitHub issue #5). Nothing changes for teachers or students.
