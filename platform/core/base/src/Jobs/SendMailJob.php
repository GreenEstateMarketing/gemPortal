<?php

namespace Botble\Base\Jobs;

use Botble\Base\Supports\EmailAbstract;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Log;
use Mail;

class SendMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var string
     */
    public $content;

    /**
     * @var string
     */
    public $title;

    /**
     * @var string
     */
    public $to;

    /**
     * @var array
     */
    public $args;

    /**
     * @var boolean
     */
    public $debug = false;

    /**
     * @var int
     */
    public $tries = 3;

    /**
     * Seconds to wait between attempts (e.g. a temporary SMTP outage).
     *
     * @var array
     */
    public $backoff = [60, 300];

    /**
     * SendMailJob constructor.
     * @param string $content
     * @param string $title
     * @param string $to
     * @param array $args
     * @param bool $debug
     */
    public function __construct($content, $title, $to, $args, $debug = false)
    {
        $this->content = $content;
        $this->title = $title;
        $this->to = $to;
        $this->args = $this->encodeAttachData($args);
        $this->debug = $debug;
    }

    /**
     * Queued jobs are stored as JSON, which can't hold raw binary - so
     * in-memory attachments (EmailAbstract's 'attach_data', e.g. contract
     * PDFs) are base64-encoded here and decoded again in handle().
     */
    protected function encodeAttachData($args)
    {
        if (!is_array($args) || empty($args['attach_data'])) {
            return $args;
        }

        foreach ($args['attach_data'] as $index => $item) {
            if (isset($item['data'])) {
                $args['attach_data'][$index]['data'] = base64_encode($item['data']);
                $args['attach_data'][$index]['base64'] = true;
            }
        }

        return $args;
    }

    protected function decodeAttachData($args)
    {
        if (!is_array($args) || empty($args['attach_data'])) {
            return $args;
        }

        foreach ($args['attach_data'] as $index => $item) {
            if (!empty($item['base64'])) {
                $args['attach_data'][$index]['data'] = base64_decode($item['data']);
                unset($args['attach_data'][$index]['base64']);
            }
        }

        return $args;
    }

    /**
     * Handle the job.
     *
     * @return void
     * @throws Exception
     */
    public function handle()
    {
        try {
            Mail::to($this->to)->send(new EmailAbstract($this->content, $this->title, $this->decodeAttachData($this->args)));
        } catch (Exception $exception) {
            Log::error('Error sending queued email (attempt ' . $this->attempts() . '): ' . $exception->getMessage());

            // Rethrow so the queue retries it (see $tries/$backoff) and, if
            // every attempt fails, records it in failed_jobs instead of the
            // email silently disappearing.
            throw $exception;
        }
    }
}
