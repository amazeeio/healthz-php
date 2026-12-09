<?php

namespace AmazeeIO\Health\Format;

use AmazeeIO\Health\Check\CheckInterface;
use AmazeeIO\Health\CheckDriverInterface;

class PrometheusFormat implements FormatInterface
{

    /** @var \AmazeeIO\Health\Format\CheckDriverInterface  */
    protected $checkDriver;

    public function __construct(CheckDriverInterface $checkDriver)
    {
        $this->checkDriver = $checkDriver;
    }

    public function httpHeaderContentType()
    {
        return "text/plain";
    }

    public function formattedResults()
    {
        // Run the checks through the driver so that each check only runs once
        // per request, and the driver can reuse the statuses for pass().
        $statuses = $this->checkDriver->runChecks();

        $formattedResults = $this->checkDriver->customRunCheck(function ($applicableChecks) use ($statuses) {
            $r = [];
            foreach ($applicableChecks as $name => $check) {
                $shortName = $check->shortName();
                $metricName = sprintf("%s_info", $shortName);
                $metricHelp = sprintf("# HELP %s %s\n", $metricName, $check->description());
                $passed = ($statuses[$shortName] ?? CheckInterface::STATUS_FAIL) !== CheckInterface::STATUS_FAIL;
                $metricResult = sprintf("%s %s\n\n", $metricName, $passed ? 1 : 0);
                $r[] = $metricHelp . $metricResult;
            }
            return $r;
        });

        return implode("\n", $formattedResults);
    }

}