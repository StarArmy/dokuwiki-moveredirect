<?php

use dokuwiki\Extension\ActionPlugin;
use dokuwiki\Extension\Event;
use dokuwiki\Extension\EventHandler;

/**
 * DokuWiki Plugin moveredirect (Action Component)
 *
 * Listens for Move plugin page rename events and updates the Redirect plugin's
 * central redirect.conf file via helper_plugin_redirect.
 *
 * @license GPL 2 http://www.gnu.org/licenses/gpl-2.0.html
 */
class action_plugin_moveredirect extends ActionPlugin
{
    /**
     * Register event handlers.
     *
     * @param EventHandler $controller DokuWiki's event controller object
     */
    public function register(EventHandler $controller): void
    {
        $controller->register_hook(
            'PLUGIN_MOVE_PAGE_RENAME',
            'AFTER',
            $this,
            'handlePageRename'
        );
    }

    /**
     * Record a completed page move in redirect.conf.
     *
     * @param Event $event Event object with data keys 'src_id' and 'dst_id'
     */
    public function handlePageRename(Event $event): void
    {
        if (!$this->getConf('enabled')) {
            return;
        }

        $srcId = cleanID($event->data['src_id'] ?? '');
        $dstId = cleanID($event->data['dst_id'] ?? '');

        if ($srcId === '' || $dstId === '' || $srcId === $dstId) {
            return;
        }

        /** @var helper_plugin_redirect|null $redirectHelper */
        $redirectHelper = plugin_load('helper', 'redirect');
        if ($redirectHelper === null) {
            return;
        }

        $rawConfig = $redirectHelper->loadConfigFile();
        $updatedConfig = $this->updateRedirectConfig(
            $rawConfig,
            $srcId,
            $dstId,
            (bool)$this->getConf('flatten_chains'),
            (bool)$this->getConf('prevent_loops')
        );

        if ($updatedConfig === $rawConfig) {
            return;
        }

        if (!$redirectHelper->saveConfigFile($updatedConfig)) {
            msg(
                sprintf(
                    'Move to Redirect Bridge: could not save redirect rule (%s -> %s). Check write permissions on conf/redirect.conf.',
                    hsc($srcId),
                    hsc($dstId)
                ),
                -1
            );
        }
    }

    /**
     * Apply a single src -> dst move to the raw contents of redirect.conf.
     *
     * Preserves blank lines and comment lines. Handles loop prevention and
     * redirect-chain flattening when enabled.
     *
     * @param string $rawConfig     Current redirect.conf contents
     * @param string $srcId         Old page ID
     * @param string $dstId         New page ID
     * @param bool   $flattenChains Rewrite existing rules pointing to $srcId
     * @param bool   $preventLoops  Remove existing rules whose source is $dstId
     * @return string Updated redirect.conf contents
     */
    public function updateRedirectConfig(
        string $rawConfig,
        string $srcId,
        string $dstId,
        bool $flattenChains = true,
        bool $preventLoops = true
    ): string {
        $lines = ($rawConfig === '') ? [] : preg_split("/\r\n|\r|\n/", $rawConfig);
        $outputLines = [];
        $hasDirectRule = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Preserve blank lines and full-line comments unchanged.
            if ($trimmed === '' || strpos($trimmed, '#') === 0) {
                $outputLines[] = $line;
                continue;
            }

            // Separate optional inline comment (requires whitespace before '#')
            // so page anchors like 'page:target#section' stay attached to the target.
            $commentPart = '';
            $rulePart = $line;
            if (preg_match('/^(.*?)\s+(#.*)$/', $line, $matches)) {
                $rulePart = $matches[1];
                $commentPart = $matches[2];
            }

            $parts = preg_split('/\s+/', trim($rulePart), 2);
            if (count($parts) < 2) {
                $outputLines[] = $line;
                continue;
            }

            $ruleSrc = cleanID($parts[0]);
            $ruleTargetRaw = trim($parts[1]);

            // If a rule redirects away from the new destination page, drop it so
            // the moved page remains accessible (prevents A->B / B->A loops).
            if ($preventLoops && $ruleSrc === $dstId) {
                continue;
            }

            // Replace any stale rule that already used $srcId as its source.
            if ($ruleSrc === $srcId) {
                if (!$hasDirectRule) {
                    $outputLines[] = $this->formatRule($srcId, $dstId, $commentPart);
                    $hasDirectRule = true;
                }
                continue;
            }

            // Flatten chains: X -> srcId (optionally #anchor) becomes X -> dstId.
            if ($flattenChains && !preg_match('/^https?:\/\//i', $ruleTargetRaw)) {
                $targetParts = explode('#', $ruleTargetRaw, 2);
                $targetId = cleanID($targetParts[0]);
                $anchor = isset($targetParts[1]) ? '#' . $targetParts[1] : '';

                if ($targetId === $srcId) {
                    $newTarget = $dstId . $anchor;
                    $outputLines[] = $this->formatRule($parts[0], $newTarget, $commentPart);
                    continue;
                }
            }

            $outputLines[] = $line;
        }

        if (!$hasDirectRule) {
            // Avoid adding a redundant blank line when starting a new file.
            while (!empty($outputLines) && trim(end($outputLines)) === '') {
                array_pop($outputLines);
            }
            $outputLines[] = $this->formatRule($srcId, $dstId);
        }

        return implode("\n", $outputLines) . "\n";
    }

    /**
     * Format a single redirect.conf entry.
     *
     * @param string $src     Source page ID
     * @param string $target  Destination page ID or URL
     * @param string $comment Optional inline comment starting with '#'
     * @return string Formatted line
     */
    private function formatRule(string $src, string $target, string $comment = ''): string
    {
        $line = $src . ' ' . $target;
        if ($comment !== '') {
            $line .= ' ' . ltrim($comment);
        }
        return $line;
    }
}
