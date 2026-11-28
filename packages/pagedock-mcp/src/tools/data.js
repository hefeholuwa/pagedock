import { z } from 'zod';

/**
 * Register Collections & Encrypted Keys / Secure Calls tools on PageDock MCP Server
 * @param {import('@modelcontextprotocol/sdk/server/mcp.js').McpServer} server
 * @param {import('../client.js').PageDockClient} client
 */
export function registerDataTools(server, client) {
  server.tool(
    'list_site_keys',
    'List saved keys for a site (public key values + masked secret metadata only; secret values are never returned).',
    { slug: z.string().describe('Unique site slug identifier') },
    async ({ slug }) => {
      try {
        const res = await client.listKeys(slug);
        return { content: [{ type: 'text', text: JSON.stringify(res, null, 2) }] };
      } catch (err) {
        return { isError: true, content: [{ type: 'text', text: `Failed to list keys: ${err.message}` }] };
      }
    }
  );

  server.tool(
    'set_site_key',
    'Store an encrypted secret or public API key ({{key:NAME}}) for a site.',
    {
      slug: z.string().describe('Unique site slug identifier'),
      key_name: z.string().describe('Key name (e.g. STRIPE_SECRET_KEY)'),
      key_value: z.string().describe('Key value'),
      is_secret: z.boolean().optional().describe('Encrypt and hide value (auto-detected if omitted)'),
    },
    async ({ slug, key_name, key_value, is_secret }) => {
      try {
        const res = await client.setKey(slug, key_name, key_value, is_secret);
        return { content: [{ type: 'text', text: JSON.stringify(res, null, 2) }] };
      } catch (err) {
        return { isError: true, content: [{ type: 'text', text: `Failed to set key: ${err.message}` }] };
      }
    }
  );

  server.tool(
    'remove_site_key',
    'Delete a saved site key (refused if an active Secure Call references it).',
    {
      slug: z.string().describe('Unique site slug identifier'),
      key_name: z.string().describe('Key name to remove'),
    },
    async ({ slug, key_name }) => {
      try {
        const res = await client.deleteKey(slug, key_name);
        return { content: [{ type: 'text', text: JSON.stringify(res, null, 2) }] };
      } catch (err) {
        return { isError: true, content: [{ type: 'text', text: `Failed to remove key: ${err.message}` }] };
      }
    }
  );

  server.tool(
    'list_secure_calls',
    'List configured server-proxied Secure Call endpoints (POST /__pd/call/{call_name}) for a site.',
    { slug: z.string().describe('Unique site slug identifier') },
    async ({ slug }) => {
      try {
        const res = await client.listCalls(slug);
        return { content: [{ type: 'text', text: JSON.stringify(res, null, 2) }] };
      } catch (err) {
        return { isError: true, content: [{ type: 'text', text: `Failed to list secure calls: ${err.message}` }] };
      }
    }
  );

  server.tool(
    'set_secure_call',
    'Create or update a server-proxied Secure Call endpoint (POST /__pd/call/{call_name}).',
    {
      slug: z.string().describe('Unique site slug identifier'),
      call_name: z.string().describe('Endpoint name under /__pd/call/{call_name}'),
      target_url: z.string().describe('Upstream https:// API URL'),
      method: z.string().optional().describe('HTTP method (POST, GET, etc.)'),
      headers: z.record(z.string()).optional().describe('Optional headers map (supports {{key:NAME}})'),
    },
    async ({ slug, call_name, target_url, method, headers }) => {
      try {
        const res = await client.setCall(slug, { call_name, target_url, method, headers });
        return { content: [{ type: 'text', text: JSON.stringify(res, null, 2) }] };
      } catch (err) {
        return { isError: true, content: [{ type: 'text', text: `Failed to configure secure call: ${err.message}` }] };
      }
    }
  );

  server.tool(
    'list_site_data_collections',
    'List a site\'s data collection schemas, field definitions, and read/add rules.',
    { slug: z.string().describe('Unique site slug identifier') },
    async ({ slug }) => {
      try {
        const res = await client.listDataCollections(slug);
        return { content: [{ type: 'text', text: JSON.stringify(res, null, 2) }] };
      } catch (err) {
        return { isError: true, content: [{ type: 'text', text: `Failed to list collections: ${err.message}` }] };
      }
    }
  );

  server.tool(
    'set_site_collection',
    'Create or update a per-site data collection schema and read/add rules (/__pd/data/{collection}).',
    {
      slug: z.string().describe('Unique site slug identifier'),
      collection: z.string().describe('Collection name (e.g. waitlist, guestbook, products)'),
      fields: z.array(z.object({
        name: z.string(),
        type: z.enum(['text', 'long_text', 'number', 'boolean', 'email', 'url', 'date']).optional(),
        required: z.boolean().optional(),
      })).optional(),
      read_rule: z.enum(['public', 'private']).optional(),
      add_rule: z.enum(['public', 'private']).optional(),
    },
    async ({ slug, collection, fields, read_rule, add_rule }) => {
      try {
        const res = await client.setDataCollection(slug, { collection, fields, read_rule, add_rule });
        return { content: [{ type: 'text', text: JSON.stringify(res, null, 2) }] };
      } catch (err) {
        return { isError: true, content: [{ type: 'text', text: `Failed to configure collection: ${err.message}` }] };
      }
    }
  );
}
