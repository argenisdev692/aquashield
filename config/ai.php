<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default AI Provider Names
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the AI providers below should be the
    | default for AI operations when no explicit provider is provided
    | for the operation. This should be any provider defined below.
    |
    */

    'default' => 'openai',
    'default_for_images' => 'gemini',
    'default_for_audio' => 'openai',
    'default_for_transcription' => 'openai',
    'default_for_embeddings' => 'openai',
    'default_for_reranking' => 'cohere',
    'default_for_classification' => 'typesafe',
    'default_for_evaluation' => env('AI_EVALUATOR_PROVIDER', 'anthropic'),

    /*
     * Ordered fallback for text generation. The caller's preferred provider is
     * always tried first; this list is only the fallback. Keep the provider
     * model ids explicit in `providers.*.models` so a package update cannot
     * silently change the model in production.
     */
    'failover_order' => env('AI_FAILOVER_ORDER', 'openai,anthropic,gemini'),

    'prompt_cache' => [
        'enabled' => env('AI_PROMPT_CACHE_ENABLED', true),
        'log_usage' => env('AI_PROMPT_CACHE_LOG_USAGE', true),
    ],

    'post' => [
        'text_provider' => env('POST_AI_TEXT_PROVIDER', 'anthropic'),
        'text_model' => env('POST_AI_TEXT_MODEL', 'claude-sonnet-5-5'),
        /*
         * Selectable writing providers. Each entry pins the model id for that
         * provider so a staff choice can never send an Anthropic model name to
         * OpenAI (or the reverse). Only these keys are accepted by the AI
         * endpoints; the evaluator provider below stays reserved for the
         * independent quality review and cannot be selected as the writer.
         */
        'text_models' => [
            'anthropic' => env('POST_AI_ANTHROPIC_MODEL', env('ANTHROPIC_TEXT_MODEL', 'claude-sonnet-5-5')),
            'openai' => env('POST_AI_OPENAI_MODEL', env('OPENAI_TEXT_MODEL', 'gpt-4o')),
            'gemini' => env('POST_AI_GEMINI_MODEL', env('GEMINI_TEXT_MODEL', 'gemini-2.5-pro')),
        ],
        'evaluation_provider' => env('POST_AI_EVALUATOR_PROVIDER', 'openai'),
        'evaluation_model' => env('POST_AI_EVALUATOR_MODEL', 'gpt-4o'),
        'image_provider' => env('POST_AI_IMAGE_PROVIDER', 'openai'),
        'image_model' => env('POST_AI_IMAGE_MODEL', 'gpt-image-2.6-sunburst'),
        'image_size' => env('POST_AI_IMAGE_SIZE', '3:2'),
        'timeout' => (int) env('POST_AI_TIMEOUT', 120),
        'daily_generations' => (int) env('POST_AI_DAILY_GENERATIONS', 20),
        'daily_topic_requests' => (int) env('POST_AI_DAILY_TOPICS', 40),
    ],

    'social_media' => [
        /*
         * Model ids are pinned per provider because the failover loop may run
         * the same prompt on a different provider. `evaluator_model` belongs to
         * `ai.default_for_evaluation`; set AI_EVALUATOR_PROVIDER to a provider
         * different from the writer for a genuinely independent judge.
         */
        'text_models' => [
            'anthropic' => env('SOCIAL_MEDIA_AI_ANTHROPIC_MODEL') ?: (env('ANTHROPIC_TEXT_MODEL') ?: 'claude-sonnet-5-5'),
            'openai' => env('SOCIAL_MEDIA_AI_OPENAI_MODEL') ?: (env('OPENAI_TEXT_MODEL') ?: 'gpt-4o'),
            'gemini' => env('SOCIAL_MEDIA_AI_GEMINI_MODEL') ?: (env('GEMINI_TEXT_MODEL') ?: 'gemini-2.5-pro'),
        ],
        'evaluator_model' => env('SOCIAL_MEDIA_AI_EVALUATOR_MODEL') ?: (env('ANTHROPIC_TEXT_MODEL') ?: 'claude-sonnet-5-5'),
        'timeout' => (int) env('SOCIAL_MEDIA_AI_TIMEOUT', 120),
        'daily_generations' => (int) env('SOCIAL_MEDIA_AI_DAILY_GENERATIONS', 20),
        'daily_topic_requests' => (int) env('SOCIAL_MEDIA_AI_DAILY_TOPICS', 40),
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | Below you may configure caching strategies for AI related operations
    | such as embedding generation. You are free to adjust these values
    | based on your application's available caching stores and needs.
    |
    */

    'caching' => [
        'embeddings' => [
            'cache' => false,
            'store' => env('CACHE_STORE', 'database'),
            'individually' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Providers
    |--------------------------------------------------------------------------
    |
    | Below are each of your AI providers defined for this application. Each
    | represents an AI provider and API key combination which can be used
    | to perform tasks like text, image, and audio creation via agents.
    |
    */

    'providers' => [
        'anthropic' => [
            'driver' => 'anthropic',
            'key' => env('ANTHROPIC_API_KEY'),
            'url' => env('ANTHROPIC_URL', 'https://api.anthropic.com/v1'),
            'models' => [
                'text' => ['default' => env('ANTHROPIC_TEXT_MODEL') ?: 'claude-sonnet-5-5'],
            ],
        ],

        'azure' => [
            'driver' => 'azure',
            'key' => env('AZURE_OPENAI_API_KEY'),
            'url' => env('AZURE_OPENAI_URL'),
            'api_version' => env('AZURE_OPENAI_API_VERSION', '2025-04-01-preview'),
            'deployment' => env('AZURE_OPENAI_DEPLOYMENT', 'gpt-4o'),
            'embedding_deployment' => env('AZURE_OPENAI_EMBEDDING_DEPLOYMENT', 'text-embedding-3-small'),
            'image_deployment' => env('AZURE_OPENAI_IMAGE_DEPLOYMENT', 'gpt-image-1'),
            'store' => env('AZURE_OPENAI_STORE', true),
        ],

        'bedrock' => [
            'driver' => 'bedrock',
            'region' => env('AWS_BEDROCK_REGION', 'us-east-1'),
            'key' => env('AWS_BEARER_TOKEN_BEDROCK'),
            'access_key_id' => env('AWS_ACCESS_KEY_ID'),
            'secret_access_key' => env('AWS_SECRET_ACCESS_KEY'),
            'session_token' => env('AWS_SESSION_TOKEN'),
            'use_default_credential_provider' => env('AWS_USE_DEFAULT_CREDENTIALS', true),
            'assume_role' => [
                'arn' => env('AWS_BEDROCK_ASSUME_ROLE_ARN'),
                'session_name' => env('AWS_BEDROCK_ASSUME_ROLE_SESSION_NAME'),
                'duration_seconds' => env('AWS_BEDROCK_ASSUME_ROLE_DURATION_SECONDS'),
                'external_id' => env('AWS_BEDROCK_ASSUME_ROLE_EXTERNAL_ID'),
            ],
        ],

        'cohere' => [
            'driver' => 'cohere',
            'key' => env('COHERE_API_KEY'),
        ],

        'deepseek' => [
            'driver' => 'deepseek',
            'key' => env('DEEPSEEK_API_KEY'),
        ],

        'eleven' => [
            'driver' => 'eleven',
            'key' => env('ELEVENLABS_API_KEY'),
        ],

        'gemini' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
            'url' => env('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta/'),
            'models' => [
                'text' => ['default' => env('GEMINI_TEXT_MODEL') ?: 'gemini-2.5-pro'],
            ],
        ],

        'groq' => [
            'driver' => 'groq',
            'key' => env('GROQ_API_KEY'),
        ],

        'jina' => [
            'driver' => 'jina',
            'key' => env('JINA_API_KEY'),
        ],

        'mistral' => [
            'driver' => 'mistral',
            'key' => env('MISTRAL_API_KEY'),
        ],

        'ollama' => [
            'driver' => 'ollama',
            'key' => env('OLLAMA_API_KEY', ''),
            'url' => env('OLLAMA_URL', 'http://localhost:11434'),
        ],

        'openai' => [
            'driver' => 'openai',
            'key' => env('OPENAI_API_KEY'),
            'url' => env('OPENAI_URL', 'https://api.openai.com/v1'),
            'store' => env('OPENAI_STORE', true),
            'models' => [
                'text' => ['default' => env('OPENAI_TEXT_MODEL') ?: 'gpt-4o'],
            ],
        ],

        'openai-compatible' => [
            'driver' => 'openai-compatible',
            'url' => env('OPENAI_COMPATIBLE_URL'),
            'key' => env('OPENAI_COMPATIBLE_API_KEY'),
        ],

        'openrouter' => [
            'driver' => 'openrouter',
            'key' => env('OPENROUTER_API_KEY'),
        ],

        'typesafe' => [
            'driver' => 'typesafe',
            'key' => env('TYPESAFE_API_KEY'),
        ],

        'voyageai' => [
            'driver' => 'voyageai',
            'key' => env('VOYAGEAI_API_KEY'),
        ],

        'xai' => [
            'driver' => 'xai',
            'key' => env('XAI_API_KEY'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Campaigns — image generation
    |--------------------------------------------------------------------------
    |
    | Pinned per module so `default_for_images` (Gemini) cannot silently decide
    | which API bills the campaign artwork. `image_size` lives in the renderer
    | because it depends on the provider's size vocabulary (pixels vs ratios).
    |
    */
    'campaigns' => [
        'image_provider' => env('CAMPAIGN_AI_IMAGE_PROVIDER', 'openai'),
        'image_model' => env('CAMPAIGN_AI_IMAGE_MODEL', env('POST_AI_IMAGE_MODEL', 'gpt-image-2.6-sunburst')),
        'image_style' => env('CAMPAIGN_AI_IMAGE_STYLE', 'photorealistic, natural light, editorial advertising photography'),
        'daily_generations' => (int) env('CAMPAIGN_DAILY_GENERATIONS', 10),
        'daily_assets' => (int) env('CAMPAIGN_DAILY_ASSETS', 100),
        'video_estimate_minor_per_second' => (int) env('CAMPAIGN_VIDEO_ESTIMATE_MINOR_PER_SECOND', 25),
        'kling_resolution' => env('KLING_RESOLUTION', '1080p'),
    ],

];
