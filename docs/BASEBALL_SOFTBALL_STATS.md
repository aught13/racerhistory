# Baseball and softball stats

Baseball and softball share the team/opponent totals workflow and storage. The current scope does not include player-level stat rows.

## Admin entry and imports

- Game entry is available from the Admin game view.
- Team and opponent totals can be entered directly or previewed from a public `goracers.com` box-score URL.
- The downloadable CSV template accepts one totals row per side, inning-score rows, and optional attendance or official rows. The importer page includes a field-by-field guide.
- Only `goracers.com` and its subdomains are accepted as URL sources.

## Cumulative season totals

Game totals do not change season totals automatically. Select **Apply this game to cumulative season totals** when saving a game to add it. The game records that choice, so saving an already-applied game replaces its previous contribution rather than adding it twice. Clearing the option removes that game's contribution. Leave it unchecked when the game is already included in a pre-existing aggregate.

Season totals can also be edited directly for fields not available in a game-level team aggregate. Missing values remain blank; they are not inferred as zero.

## Baseball-specific values

- Innings pitched use NCAA notation in forms and CSV (`2.1` means two innings and one out). Storage uses integer outs.
- An `X` inning score means the half-inning was not played. It is not imported as a zero.
- Batting average, total bases, slugging percentage, on-base percentage, ERA, batting average allowed, and fielding rates are derived for display. ERA uses the sport's configured regulation length (nine innings for baseball and seven for softball).
- The shared tables store source totals under `stat_baseball_game_team`, `stat_baseball_game_opponent`, `stat_baseball_season_team`, and `stat_baseball_season_opponent`.
