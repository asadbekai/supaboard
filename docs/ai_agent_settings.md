# AI Agent Settings Documentation

This document provides a comprehensive overview of the Artificial Intelligence (AI) agent settings in the current version of Support Board, detailing its features and capabilities, which represent a significant evolution from previous versions.

## Dual AI System Overview

The current Support Board platform integrates a powerful dual AI system, allowing administrators to choose between two distinct types of AI agents to manage conversations. This provides flexibility and allows for a wide range of applications, from simple, guided conversations to highly intelligent, context-aware interactions.

The two primary AI systems are:

1.  **Internal AI Simple Agent (Dialogflow-based)**: A robust system for creating structured, intent-based chatbots.
2.  **External AI Agent (OpenAI-powered)**: A highly advanced system that leverages the power of OpenAI's models for more dynamic and intelligent conversations.

---

## 1. Internal AI Simple Agent (Dialogflow-based)

This AI agent is powered by Google's Dialogflow, a natural language understanding (NLU) platform used to design and integrate conversational user interfaces. It is ideal for creating structured conversations, handling frequently asked questions, and guiding users through specific processes.

-   **Admin Panel Location**: `Settings > Artificial Intelligence > Google`
-   **Activation Setting**: To enable this agent, check the **Dialogflow chatbot** (`dialogflow-active`) checkbox.

### Key Features:

-   **Intent Recognition**: Understands the user's intention and provides predefined responses.
-   **Natural Language Understanding (NLU)**: Processes and understands human language.
-   **Rule-based Conversation Flows**: Design structured conversation paths to guide users.
-   **Knowledge Base Integration**: Can be connected to a knowledge base to provide answers from existing documentation.

---

## 2. External AI Agent (OpenAI-powered)

This agent utilizes OpenAI's powerful language models (like GPT-4) to provide more human-like and intelligent responses. It's suitable for open-ended conversations, complex problem-solving, and providing in-depth information.

-   **Admin Panel Location**: `Settings > Artificial Intelligence > OpenAI`
-   **Activation Setting**: To enable this agent, check the **Chatbot** (`open-ai-active`) checkbox.

### OpenAI Chatbot Modes

The OpenAI agent can be configured to operate in one of four distinct modes, each tailored to a specific use case:

| Mode                                        | Description                                                                                             | Use Case                                                      |
| ------------------------------------------- | ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| **All questions**                           | The AI will attempt to answer any question from the user, acting as a general-purpose AI agent.         | General support, open-ended conversations.                    |
| **Only questions related to your sources**  | The AI will only answer questions based on the information available in your knowledge base or other data sources. | Providing support based on your product documentation.        |
| **Only general questions**                  | The AI will only engage in general conversation and will not attempt to answer specific or complex queries. | A simple chatbot for basic interactions.                        |
| **Assistant**                               | A more advanced mode that leverages OpenAI's Assistant capabilities, allowing for more complex and stateful conversations. | Advanced support scenarios requiring context and memory.       |

You can select the desired mode from the **Chatbot mode** (`open-ai-mode`) dropdown in the OpenAI settings.

---

## 3. Advanced AI Features

Beyond the two main AI agents, the current version of Support Board includes several advanced AI-powered features to enhance both the user and agent experience:

-   **Smart Reply**: Provides real-time, AI-generated response suggestions to human agents during a conversation.
-   **Message Rewriting**: Allows agents to use AI to improve the clarity, tone, and grammar of their messages before sending them.
-   **Spelling Correction**: Automatically corrects spelling mistakes in both user and agent messages.
-   **Context Awareness**: The AI maintains the context of the conversation, allowing for more relevant and coherent responses.
-   **Human Takeover**: A seamless process for escalating a conversation from an AI agent to a human agent when necessary.

These features can be configured within the **Artificial Intelligence** settings panel.

---

## 4. Internal AI Development Guide

This section is for developers looking to integrate a third-party AI service into Support Board, creating a new AI agent alongside the existing Dialogflow and OpenAI integrations.

### Architecture Overview

The AI system is designed to be extensible. The core logic checks for active AI services and routes messages accordingly. To add a new AI provider, you will need to modify several key files to register your service and handle its specific API calls.

### Key Files for Integration

Here is a list of the core files you will need to modify to integrate a new AI agent:

-   **`script/apps/dialogflow/functions.php`**: This is the main AI processing engine. You would add your new functions here to handle API calls to your third AI service, similar to how `sb_open_ai_message()` is implemented.
-   **`script/apps/dialogflow/settings.json`**: To allow administrators to configure your new AI agent, you will need to add new settings to this file. This will render the required fields (API keys, endpoints, etc.) in the 'Artificial Intelligence' settings area.
-   **`script/include/functions.php`**: This file contains the `sb_chatbot_active()` function. You must extend this function to include a check for your new AI service, so the system knows when it's active.
-   **`script/include/functions_messages.php`**: The `sb_messaging_platforms_functions()` function in this file is the entry point for processing incoming messages. You will need to add logic here to route messages to your new AI agent when it is active.
-   **`script/include/components.php`**: To make the system aware of your new AI app and its settings tab, you may need to register it within the `$apps` array.

### Extension Points and Implementation Steps

1.  **Register the new AI agent**:
    -   Modify `script/apps/dialogflow/settings.json` to add the configuration UI for your agent (e.g., API key fields).
    -   Define a unique constant to identify your new AI agent, for example, `SB_THIRD_AI_SYSTEM`.

2.  **Activate the agent**:
    -   Update the `sb_chatbot_active()` function in `script/include/functions.php` to recognize your new agent:
        ```php
        function sb_chatbot_active($check_dialogflow = true, $check_open_ai = true, $check_third_ai = true, $source = false) {
            // ... existing code ...
            if ($check_third_ai && defined('SB_THIRD_AI_SYSTEM') && sb_get_setting('third-ai-active')) {
                return true;
            }
            // ... existing code ...
        }
        ```

3.  **Implement the core logic**:
    -   In `script/apps/dialogflow/functions.php`, create your main processing functions (e.g., `sb_third_ai_message()`, `sb_third_ai_curl()`).
    -   This function will be responsible for sending the message to your AI's API and processing the response.

4.  **Route messages**:
    -   In `script/include/functions_messages.php`, within `sb_messaging_platforms_functions()`, add a condition to call your new function when your agent is active.
        ```php
        // ... inside sb_messaging_platforms_functions() ...
        $third_ai_active = sb_chatbot_active(false, false, true);

        if ($third_ai_active) {
            // Call your new AI processing function
            $response = sb_third_ai_message($message, $conversation_id);
            // ... handle response ...
        } else if ($dialogflow_active) {
            // ... existing dialogflow logic ...
        }
        // ...
        ```

This modular approach allows for the integration of various AI providers while leveraging the existing Support Board infrastructure for message and conversation management.