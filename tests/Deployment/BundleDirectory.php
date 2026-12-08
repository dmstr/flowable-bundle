<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Deployment;

/**
 * Writes a process bundle into a fresh temporary directory, so a test may
 * change its files. {@see remove()} deletes it again.
 */
final class BundleDirectory
{
    public const string BPMN_NS = 'http://www.omg.org/spec/BPMN/20100524/MODEL';

    /** The split layout: bpmn/, dmn/, event-registry/. */
    public static function split(): string
    {
        return self::write([
            'bpmn/order.bpmn20.xml' => self::bpmn(['orderProcess' => 'Order']),
            'bpmn/order-start.schema.json' => "{\"type\": \"object\"}\n",
            'dmn/discount.dmn' => "<definitions id=\"discount\"/>\n",
            'event-registry/order.event' => "{\"key\": \"orderPlaced\"}\n",
            'event-registry/order.channel' => "{\"key\": \"orderChannel\"}\n",
        ]);
    }

    /** The flat layout, e.g. a ConfigMap mount. */
    public static function flat(): string
    {
        return self::write([
            'order.bpmn20.xml' => self::bpmn(['orderProcess' => 'Order']),
            'order.schema.json' => "{\"type\": \"object\"}\n",
            'discount.dmn' => "<definitions id=\"discount\"/>\n",
            'order.event' => "{\"key\": \"orderPlaced\"}\n",
        ]);
    }

    /** @param array<string, string> $files relative path => content */
    public static function write(array $files): string
    {
        $directory = sys_get_temp_dir() . '/flowable-bundle-test-' . bin2hex(random_bytes(6));
        foreach ($files as $path => $content) {
            $file = $directory . '/' . $path;
            if (!is_dir(\dirname($file))) {
                mkdir(\dirname($file), 0o777, true);
            }
            file_put_contents($file, $content);
        }
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }

        return $directory;
    }

    /**
     * A BPMN file with one process per entry and a diagram part.
     *
     * @param array<string, string> $processes process key => name of its user task
     */
    public static function bpmn(array $processes, string $diagramX = '100'): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<definitions xmlns="' . self::BPMN_NS . '" xmlns:bpmndi="http://www.omg.org/spec/BPMN/20100524/DI" '
            . 'xmlns:dc="http://www.omg.org/spec/DD/20100524/DC" targetNamespace="test">' . "\n";
        foreach ($processes as $key => $task) {
            $xml .= '  <process id="' . $key . '" isExecutable="true">' . "\n"
                . '    <startEvent id="start"/>' . "\n"
                . '    <userTask id="task" name="' . $task . '"/>' . "\n"
                . '    <sequenceFlow id="f1" sourceRef="start" targetRef="task"/>' . "\n"
                . '  </process>' . "\n";
        }
        $xml .= '  <bpmndi:BPMNDiagram id="diagram"><bpmndi:BPMNPlane id="plane">'
            . '<bpmndi:BPMNShape id="shape" bpmnElement="task"><dc:Bounds x="' . $diagramX . '" y="0" width="10" height="10"/></bpmndi:BPMNShape>'
            . '</bpmndi:BPMNPlane></bpmndi:BPMNDiagram>' . "\n"
            . '</definitions>' . "\n";

        return $xml;
    }

    public static function remove(string $directory): void
    {
        foreach (glob($directory . '/*') ?: [] as $entry) {
            is_dir($entry) ? self::remove($entry) : unlink($entry);
        }
        @rmdir($directory);
    }
}
