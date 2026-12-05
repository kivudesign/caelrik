<script setup>
// Every Bootstrap icon installed with Caelrik, searchable by name, tag and category
// (site/public/icons/icons.json, written by site/tools/icons.php from the package's own files).
// Choosing an icon copies its name and shows how to use it.
import { computed, onMounted, ref } from 'vue';
import { withBase } from 'vitepress';

// Drawn at first, then all of them on demand: the page stays quick.
const PAGE = 240;

const icons = ref([]);
const version = ref('');
const failed = ref(false);
const query = ref('');
const category = ref('');
const shown = ref(PAGE);
const chosen = ref(null);
const said = ref('');

onMounted(async () => {
  try {
    const response = await fetch(withBase('/icons/icons.json'));
    const data = await response.json();
    icons.value = data.icons;
    version.value = data.version;
  } catch {
    failed.value = true;
  }
});

const categories = computed(() => [...new Set(icons.value.flatMap((icon) => icon.categories))].sort());

// Every word of the search is in the name, a tag or a category.
const found = computed(() => {
  const words = query.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
  return icons.value.filter((icon) => {
    if (category.value && !icon.categories.includes(category.value)) {
      return false;
    }
    const text = [icon.name, ...icon.tags, ...icon.categories].join(' ').toLowerCase();
    return words.every((word) => text.includes(word));
  });
});
const visible = computed(() => found.value.slice(0, shown.value));
const count = computed(() => (found.value.length === 1 ? '1 icon' : `${found.value.length} icons`));

const reset = () => {
  shown.value = PAGE;
};

const choose = async (icon) => {
  chosen.value = icon;
  try {
    await navigator.clipboard.writeText(icon.name);
    said.value = `${icon.name} copied.`;
  } catch {
    said.value = `${icon.name} chosen.`;
  }
};
</script>

<template>
  <div class="caelrik-icons">
    <p v-if="failed">The list of icons could not be loaded. See <a href="https://icons.getbootstrap.com">icons.getbootstrap.com</a>.</p>
    <template v-else>
      <div class="caelrik-icons__tools" role="search">
        <label>
          <span>Find an icon</span>
          <input v-model="query" type="search" placeholder="delete, arrow, user…" autocomplete="off" @input="reset">
        </label>
        <label>
          <span>Category</span>
          <select v-model="category" @change="reset">
            <option value="">All categories</option>
            <option v-for="name in categories" :key="name" :value="name">{{ name }}</option>
          </select>
        </label>
        <p class="caelrik-icons__count" role="status">
          {{ icons.length ? count : 'Loading the icons…' }}<span v-if="said">. {{ said }}</span>
        </p>
      </div>

      <div v-if="chosen" class="caelrik-icons__chosen">
        <svg aria-hidden="true" focusable="false" viewBox="0 0 16 16" v-html="chosen.svg" />
        <div>
          <p class="caelrik-icons__name"><code>{{ chosen.name }}</code></p>
          <p v-if="chosen.categories.length || chosen.tags.length" class="caelrik-icons__tags">
            {{ [...chosen.categories, ...chosen.tags].join(' · ') }}
          </p>
          <pre><code>Action::link('…', '…', '…')->icon('{{ chosen.name }}');
Navigation::make('main')->item('…', '/', icon: '{{ chosen.name }}');
echo Icon::make('{{ chosen.name }}');</code></pre>
        </div>
      </div>

      <ul class="caelrik-icons__list">
        <li v-for="icon in visible" :key="icon.name">
          <button
            type="button"
            :aria-pressed="chosen?.name === icon.name ? 'true' : 'false'"
            :title="icon.tags.join(', ')"
            @click="choose(icon)"
          >
            <svg aria-hidden="true" focusable="false" viewBox="0 0 16 16" v-html="icon.svg" />
            <span>{{ icon.name }}</span>
          </button>
        </li>
      </ul>
      <p v-if="found.length > shown">
        <button type="button" class="caelrik-icons__more" @click="shown = found.length">
          Show all {{ count }}
        </button>
      </p>
      <p v-if="version" class="caelrik-icons__version">
        Bootstrap Icons {{ version }}, as installed with Caelrik.
      </p>
    </template>
  </div>
</template>
