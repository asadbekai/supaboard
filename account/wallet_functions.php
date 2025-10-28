<?php

/*
 * ===================================================================
 * WALLET API FUNCTIONS
 * ===================================================================
 * Token wallet system for managing user token balances
 * � 2025 Sapienta AI. All rights reserved.
 */

/**
 * Get user token balance
 * @param int $user_id - User ID (optional, defaults to current user)
 * @return array - Token balance information
 */
function wallet_get_balance($user_id = false) {
    if (!$user_id) {
        $user_id = get_active_account_id();
    }
    
    $user_id = db_escape($user_id, true);
    $user_data = db_get('SELECT token_balance, email, first_name, last_name FROM users WHERE id = ' . $user_id);
    
    if (!$user_data) {
        return sb_error('user-not-found', 'wallet_get_balance');
    }
    
    return [
        'user_id' => intval($user_id),
        'email' => sb_isset($user_data, 'email'),
        'token_balance' => intval(sb_isset($user_data, 'token_balance', 0)),
        'formatted_balance' => membership_format_token_number(sb_isset($user_data, 'token_balance', 0))
    ];
}

/**
 * Add tokens to user wallet
 * @param int $user_id - User ID
 * @param int $tokens - Number of tokens to add
 * @param string $note - Optional note for transaction log
 * @return array|bool - Success response or error
 */
function wallet_add_tokens($user_id, $tokens, $note = '') {
    // Only super admin can add tokens manually
    if (!super_admin()) {
        return sb_error('unauthorized', 'wallet_add_tokens');
    }
    
    $user_id = db_escape($user_id, true);
    $tokens = intval($tokens);
    
    if ($tokens <= 0) {
        return sb_error('invalid-amount', 'wallet_add_tokens');
    }
    
    // Get current balance
    $current_balance = db_get('SELECT token_balance FROM users WHERE id = ' . $user_id);
    if (!$current_balance) {
        return sb_error('user-not-found', 'wallet_add_tokens');
    }
    
    $old_balance = intval(sb_isset($current_balance, 'token_balance', 0));
    
    // Add tokens
    $result = db_query('UPDATE users SET token_balance = token_balance + ' . $tokens . ' WHERE id = ' . $user_id);
    
    if ($result) {
        $new_balance = $old_balance + $tokens;
        
        // Log the transaction
        $note_escaped = db_escape($note ? $note : 'Manual token addition by admin');
        db_query('INSERT INTO token_usage_log (user_id, operation_type, model, tokens_used, cost, timestamp) VALUES (' . 
                 $user_id . ', "admin_add", "' . $note_escaped . '", -' . $tokens . ', NULL, NOW())');
        
        return [
            'success' => true,
            'user_id' => intval($user_id),
            'tokens_added' => $tokens,
            'old_balance' => $old_balance,
            'new_balance' => $new_balance,
            'formatted_balance' => membership_format_token_number($new_balance),
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
    
    return sb_error('database-error', 'wallet_add_tokens');
}

/**
 * Deduct tokens from user wallet
 * @param int $user_id - User ID
 * @param int $tokens - Number of tokens to deduct
 * @param string $note - Optional note for transaction log
 * @return array|bool - Success response or error
 */
function wallet_deduct_tokens($user_id, $tokens, $note = '') {
    // Only super admin can deduct tokens manually
    if (!super_admin()) {
        return sb_error('unauthorized', 'wallet_deduct_tokens');
    }
    
    $user_id = db_escape($user_id, true);
    $tokens = intval($tokens);
    
    if ($tokens <= 0) {
        return sb_error('invalid-amount', 'wallet_deduct_tokens');
    }
    
    // Get current balance
    $current_balance = db_get('SELECT token_balance FROM users WHERE id = ' . $user_id);
    if (!$current_balance) {
        return sb_error('user-not-found', 'wallet_deduct_tokens');
    }
    
    $old_balance = intval(sb_isset($current_balance, 'token_balance', 0));
    
    if ($old_balance < $tokens) {
        return sb_error('insufficient-tokens', 'wallet_deduct_tokens', [
            'required' => $tokens,
            'available' => $old_balance
        ]);
    }
    
    // Deduct tokens
    $result = db_query('UPDATE users SET token_balance = token_balance - ' . $tokens . ' WHERE id = ' . $user_id . ' AND token_balance >= ' . $tokens);
    
    if ($result) {
        $new_balance = $old_balance - $tokens;
        
        // Log the transaction
        $note_escaped = db_escape($note ? $note : 'Manual token deduction by admin');
        db_query('INSERT INTO token_usage_log (user_id, operation_type, model, tokens_used, cost, timestamp) VALUES (' . 
                 $user_id . ', "admin_deduct", "' . $note_escaped . '", ' . $tokens . ', NULL, NOW())');
        
        return [
            'success' => true,
            'user_id' => intval($user_id),
            'tokens_deducted' => $tokens,
            'old_balance' => $old_balance,
            'new_balance' => $new_balance,
            'formatted_balance' => membership_format_token_number($new_balance),
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
    
    return sb_error('database-error', 'wallet_deduct_tokens');
}

/**
 * Get wallet transaction history
 * @param int $user_id - User ID
 * @param string $date_from - Start date (optional)
 * @param string $date_to - End date (optional)
 * @param int $limit - Number of records to return (default: 50)
 * @param int $offset - Number of records to skip (for pagination, default: 0)
 * @return array - Transaction history with total count
 */
function wallet_get_transactions($user_id, $date_from = false, $date_to = false, $limit = 50, $offset = 0) {
    $user_id = db_escape($user_id, true);
    $limit = intval($limit);
    $offset = intval($offset);
    
    $where = 'WHERE user_id = ' . $user_id;
    
    if ($date_from) {
        $where .= ' AND timestamp >= "' . db_escape($date_from) . '"';
    }
    if ($date_to) {
        $where .= ' AND timestamp <= "' . db_escape($date_to) . '"';
    }
    
    // Filter out small embedding tokens (typically 1-5 tokens) to reduce noise in display
    $where .= ' AND tokens_used > 5';
    
    // Get total count for pagination
    $count_query = 'SELECT COUNT(*) as total FROM token_usage_log ' . $where;
    $total_result = db_get($count_query);
    $total_count = $total_result ? intval($total_result['total']) : 0;
    
    // Get transactions without JOIN for now (simpler, always works)
    $query = 'SELECT * FROM token_usage_log ' . $where . ' ORDER BY timestamp DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
    
    $transactions = db_get($query, false);
    
    if (!$transactions) {
        $transactions = [];
    }
    
    // Format client names - get actual names from customer database
    $user_token = db_get('SELECT token FROM users WHERE id = ' . $user_id);
    $user_token = sb_isset($user_token, 'token');
    
    foreach ($transactions as &$tx) {
        if (!empty($tx['conversation_id']) && $user_token) {
            // Load customer config to get their database
            $config_path = dirname(dirname(__FILE__)) . '/script/config/config_' . $user_token . '.php';
            if (file_exists($config_path)) {
                require_once($config_path);
                
                // Query customer database for conversation and user details
                $customer_db = new mysqli(SB_DB_HOST, SB_DB_USER, SB_DB_PASSWORD, SB_DB_NAME);
                if (!$customer_db->connect_error) {
                    $conv_query = 'SELECT c.user_id, u.first_name, u.last_name, u.email 
                                   FROM sb_conversations c 
                                   LEFT JOIN sb_users u ON c.user_id = u.id 
                                   WHERE c.id = ' . intval($tx['conversation_id']);
                    $result = $customer_db->query($conv_query);
                    if ($result && $row = $result->fetch_assoc()) {
                        if (!empty($row['first_name']) || !empty($row['last_name'])) {
                            $tx['client_name'] = trim($row['first_name'] . ' ' . $row['last_name']);
                        } else if (!empty($row['email'])) {
                            $tx['client_name'] = $row['email'];
                        } else if (!empty($row['user_id'])) {
                            $tx['client_name'] = 'User #' . $row['user_id'];
                        } else {
                            $tx['client_name'] = 'Client #' . $tx['conversation_id'];
                        }
                    } else {
                        $tx['client_name'] = 'Client #' . $tx['conversation_id'];
                    }
                    $customer_db->close();
                } else {
                    $tx['client_name'] = 'Client #' . $tx['conversation_id'];
                }
            } else {
                $tx['client_name'] = 'Client #' . $tx['conversation_id'];
            }
        } else {
            $tx['client_name'] = 'System';
        }
    }
    
    return [
        'user_id' => intval($user_id),
        'transactions' => $transactions,
        'count' => is_array($transactions) ? count($transactions) : 0,
        'total_count' => $total_count
    ];
}

/**
 * Get embeddings usage (hidden from normal stats but still tracked)
 * @param int $user_id - User ID
 * @param string $date_from - Start date (optional)
 * @param string $date_to - End date (optional)
 * @return array - Embeddings usage stats
 */
function wallet_get_embeddings_usage($user_id, $date_from = false, $date_to = false) {
    $user_id = db_escape($user_id, true);
    
    $where = 'WHERE user_id = ' . $user_id . ' AND operation_type IN ("text-embedding-3-small", "ada")';
    
    if ($date_from) {
        $where .= ' AND timestamp >= "' . db_escape($date_from) . '"';
    }
    if ($date_to) {
        $where .= ' AND timestamp <= "' . db_escape($date_to) . '"';
    }
    
    $totals = db_get('SELECT SUM(tokens_used) as total_tokens, COUNT(*) as operations FROM token_usage_log ' . $where);
    
    return [
        'user_id' => intval($user_id),
        'total_embeddings_tokens' => intval(sb_isset($totals, 'total_tokens', 0)),
        'total_operations' => intval(sb_isset($totals, 'operations', 0)),
        'formatted_tokens' => membership_format_token_number(sb_isset($totals, 'total_tokens', 0))
    ];
}

?>